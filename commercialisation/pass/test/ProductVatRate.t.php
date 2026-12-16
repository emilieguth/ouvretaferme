<?php
namespace pass;

/**
 * Le taux des produits d'un abonnement. La souscription fige celui du produit, que la structure soit assujettie ou non
 * (`PassLib::buildProducts()`), et chaque pièce prend le régime de sa vente (`PassLib::getProductVatRates()`). Le détail
 * d'une souscription qui facture un même produit à deux taux retombe au centime sur la ventilation de sa vente
 * (`PassLib::getProductAmounts()`), au PDF, au CII, à l'UBL et dans les comptes.
 *
 * Le décor : une courgette à 2,70 € à 5,5 % et deux salades à 4,00 € à 20 %, 30,00 € en six livraisons.
 *
 * Lancement : dev/test package=pass file=ProductVatRate
 */
class ProductVatRateTest extends InvoiceContentFixtureTest {

	private ?bool $hasVatInitial = NULL;

	public function setUp(): void {

		parent::setUp();

		$this->hasVatInitial = $this->eStructure->conf()['hasVat'];
		PassLib::clearCache();

	}

	public function tearDown(): void {

		$this->eStructure->conf()['hasVat'] = $this->hasVatInitial;
		PassLib::clearCache();

		parent::tearDown();

	}

	/**
	 * Chez une structure non assujettie, les produits gardent leur taux, et rien de ce qui se vend n'en porte : une seule
	 * ligne à la souscription, les deux produits à zéro sur la finale, son PDF et son XML, la livraison, l'avoir et les
	 * parts de la clôture. Deux livraisons annulées rendent 10,00 €, quatre restent.
	 */
	public function testWithoutVat(): void {

		$this->setToday();
		$this->setHasVat(FALSE);

		$ePass = $this->subscribe($this->createOffer(['type' => Offer::COUNT]), ['startAt' => NULL] + $this->getPaid(\Clock::date()));

		$this->assertEquals([5.5, 20.0], array_values(PassLib::getProducts($ePass)->getColumn('vatRate')), 'le taux de chaque produit est figé');

		$eSale = \selling\SaleLib::getById($ePass['sale']['id']);

		$this->assertEquals([[30.0, 0.0]], $this->getPrices($eSale), 'une seule ligne, sans taux');
		$this->assertEquals([0.0, 30.0, 30.0], [(float)$eSale['vat'], $eSale['priceExcludingVat'], $eSale['priceIncludingVat']], 'aucune TVA');

		$lines = $this->getLinesByName(PassLib::getInvoiceContent($eSale));

		$this->assertEquals([6.0, 1.2617, 7.57, 0.0], $this->getLineValues($lines['Courgette du décor']), 'la courgette sur la finale');
		$this->assertEquals([12.0, 1.8692, 22.43, 0.0], $this->getLineValues($lines['Salade du décor']), 'les salades sur la finale');

		$html = $this->render($eSale['invoice']);

		$this->assertFalse(str_contains($html, '20 %') or str_contains($html, '5,5 %') or str_contains($html, '20,00 %'), 'aucun taux sur le PDF');

		foreach($this->readXml($eSale['invoice']) as $values) {
			$this->assertEquals([['0' => ['amount' => 30.0, 'vat' => 0.0]], 30.0, 30.0], [$values['byRate'], $values['amountExcludingVat'], $values['amountIncludingVat']], 'aucune TVA dans le XML');
		}

		foreach($this->readFormats($eSale['invoice']) as $format => $xmlLines) {
			$this->assertEquals([0.0], array_values(array_unique(array_column($xmlLines, 'vatRate'))), $format.' : aucune ligne avec un taux');
		}

		$this->assertTrue(DeliveryLib::done($this->getPosition($ePass, 1)), 'la première livraison faite');
		$this->assertEquals([[1.26, 0.0], [3.74, 0.0]], $this->getPrices($this->getPosition($ePass, 1)['sale']), 'la vente de la livraison, sans taux');

		foreach([2, 3] as $position) {
			$this->assertTrue(DeliveryLib::cancel($this->getPosition($ePass, $position)), 'livraison '.$position.' annulée');
			$this->assertEquals([[-5.0, 0.0]], $this->getPrices($this->getPosition($ePass, $position)['creditNote']), 'son avoir rend 5,00 € en une ligne, sans taux');
		}

		$this->assertEquals([], array_filter(PassLib::getRefundGap(PassLib::getById($ePass['id']))['rates'], fn(float $amount) => $amount !== 0.0), 'aucun écart à rendre, à aucun taux');

		$this->assertEquals(
			['deliveredTtc' => 5.0, 'delivered' => ['0' => 5.0], 'remaining' => ['0' => 15.0]],
			DeliveryLib::getSharesAt($this->eStructure, [$ePass['id']], \Clock::date())[$ePass['id']],
			'les parts de la clôture, hors taxes comme toutes taxes comprises'
		);

	}

	/**
	 * La structure devenue assujettie après la souscription : la finale et l'avoir restent sans TVA, comme leur vente.
	 */
	public function testSaleKeepsItsRegime(): void {

		$this->setToday();
		$this->setHasVat(FALSE);

		$ePass = $this->subscribe($this->createOffer(), $this->getPaid(\Clock::date()));

		$this->setHasVat(TRUE);

		$this->assertTrue(DeliveryLib::cancel($this->getPosition($ePass, 2)), 'annulée');
		$this->assertEquals([[-5.0, 0.0]], $this->getPrices($this->getPosition($ePass, 2)['creditNote']), 'l\'avoir, sans taux');
		$this->assertEquals([0.0, 0.0], array_column(PassLib::getInvoiceContent(\selling\SaleLib::getById($ePass['sale']['id']))['lines'], 'vatRate'), 'la finale, sans taux');
		$this->assertEquals(['0' => 25.0], DeliveryLib::getSharesAt($this->eStructure, [$ePass['id']], \Clock::date())[$ePass['id']]['remaining'], 'les parts de la clôture, sans taux');

	}

	/**
	 * 100,00 € de deux produits à 5,5 %, 60,00 € et 40,00 €, dont un tiers sans TVA : 33,32 € à zéro et 66,68 € à 5,5 %,
	 * soit 63,20 € hors taxes et 3,48 € de TVA. À zéro, 19,99 € et 13,33 € ; à 5,5 %, 40,01 € et 26,67 € toutes taxes
	 * comprises, soit 37,92 € et 25,28 € hors taxes. Le tout fait 96,52 € hors taxes.
	 */
	public function testProductsSharedBetweenRates(): void {

		$this->setToday();
		$this->setHasVat(TRUE);

		$eProductTurnip = $this->createProduct('Navet du décor', ['privatePrice' => 6.0, 'vat' => $this->getVat(5.5)]);
		$eProductBeet = $this->createProduct('Betterave du décor', ['privatePrice' => 4.0, 'vat' => $this->getVat(5.5)]);

		$ePass = $this->subscribe($this->createOffer(['price' => 100.0], [$eProductTurnip['id'] => 1, $eProductBeet['id'] => 1]));

		$this->shareSale($ePass['sale'], 33.32, 66.68);
		$eSale = $this->settle($ePass);

		$this->assertEquals([96.52, 3.48, 100.0], [$eSale['priceExcludingVat'], $eSale['vat'], $eSale['priceIncludingVat']], 'décor : la vente à deux taux');

		$content = PassLib::getInvoiceContent($eSale);

		$this->assertEquals(
			[
				['Navet du décor', 1, 0.0, 2.0, 19.99],
				['Navet du décor', 1, 5.5, 4.0, 37.92],
				['Betterave du décor', 2, 0.0, 2.0, 13.33],
				['Betterave du décor', 2, 5.5, 4.0, 25.28],
			],
			array_map(fn(array $line) => [$line['name'], $line['rank'], $line['vatRate'], $line['quantity'], $line['amount']], $content['lines']),
			'une ligne par produit et par taux, la quantité partagée comme le prix'
		);

		$expected = ['0' => ['amount' => 33.32, 'vat' => 0.0], '5.5' => ['amount' => 63.2, 'vat' => 3.48]];

		$pdf = $this->readPdf($this->render($eSale['invoice']));

		$this->assertEquals([$expected, 96.52, 100.0], [$pdf['byRate'], $pdf['amountExcludingVat'], $pdf['amountIncludingVat']], 'le PDF');

		foreach($this->readXml($eSale['invoice']) as $values) {
			$this->assertEquals([$expected, 96.52, 100.0], [$values['byRate'], $values['amountExcludingVat'], $values['amountIncludingVat']], 'les totaux du XML');
		}

		foreach($this->readFormats($eSale['invoice']) as $format => $lines) {

			$this->assertEquals(24, count($lines), $format.' : deux produits, deux taux, six livraisons');

			$byRate = [];
			$byRank = [];

			foreach($lines as $id => $line) {

				$this->assertTrue(abs($line['quantity'] * $line['unitPrice'] - $line['amount']) < 0.011, $format.', '.$id.' : quantité × prix au montant, au centime');

				$rank = explode('-', (string)$id)[1];

				$byRate[(string)$line['vatRate']] = round(($byRate[(string)$line['vatRate']] ?? 0.0) + $line['amount'], 2);
				$byRank[$line['name'].' '.$rank] = TRUE;

			}

			$this->assertEquals(['0' => 33.32, '5.5' => 63.2], $byRate, $format.' : les lignes de chaque taux font sa base');
			$this->assertEquals(['Navet du décor 1', 'Betterave du décor 2'], array_keys($byRank), $format.' : le rang désigne le produit');

		}

		PassLib::clearCache();

		$accounts = [];

		foreach(\selling\Item::model()->select(\selling\Item::getSelection())->whereSale($eSale)->getCollection() as $eItem) {
			$accounts[(string)$eItem['vatRate']] = array_map(fn(array $product) => [$product[0]['id'], $product[1]], PassLib::getAccountProducts($eItem));
		}

		ksort($accounts);

		$this->assertEquals([
			'0' => [[$eProductTurnip['id'], 19.99], [$eProductBeet['id'], 13.33]],
			'5.5' => [[$eProductTurnip['id'], 37.92], [$eProductBeet['id'], 25.28]],
		], $accounts, 'chaque article répartit ses produits, par leur rang');

	}

	/**
	 * Un produit à zéro et un autre à 5,5 %, 12,00 € et 18,00 €, sous une vente qui s'en écarte d'un centime, 12,01 € et
	 * 17,99 € : la carotte n'a pas été livrée sans TVA, elle garde une seule ligne. Le centime va au pain, et les lignes
	 * refont le prix, au PDF, au CII et à l'UBL.
	 */
	public function testCentIsNotDelivery(): void {

		$this->setToday();
		$this->setHasVat(TRUE);

		$eProductBread = $this->createProduct('Pain du décor', ['privatePrice' => 2.0, 'vat' => $this->getVat(0.0)]);
		$eProductCarrot = $this->createProduct('Carotte du décor', ['privatePrice' => 3.0, 'vat' => $this->getVat(5.5)]);

		$ePass = $this->subscribe($this->createOffer(['price' => 30.0], [$eProductBread['id'] => 1, $eProductCarrot['id'] => 1]));

		$this->assertEquals([12.0, 18.0], PassLib::getTotals($ePass, PassLib::getProducts($ePass)), 'décor : la part de chaque produit');

		$this->shareSale($ePass['sale'], 12.01, 17.99);
		$eSale = $this->settle($ePass);

		$this->assertEquals([29.06, 0.94, 30.0], [$eSale['priceExcludingVat'], $eSale['vat'], $eSale['priceIncludingVat']], 'décor : la vente à un centime de ses produits');

		$lines = PassLib::getInvoiceContent($eSale)['lines'];

		$this->assertEquals(
			[['Pain du décor', 0.0, 6.0, 12.01], ['Carotte du décor', 5.5, 6.0, 17.05]],
			array_map(fn(array $line) => [$line['name'], $line['vatRate'], $line['quantity'], $line['amount']], $lines),
			'une ligne par produit, le centime au produit à zéro'
		);

		$this->assertEquals($ePass['price'], round(array_sum(array_column($lines, 'amount')) + $eSale['vat'], 2), 'les lignes et la TVA font le prix');

		$pdf = $this->readPdf($this->render($eSale['invoice']));
		$expected = ['0' => ['amount' => 12.01, 'vat' => 0.0], '5.5' => ['amount' => 17.05, 'vat' => 0.94]];

		$this->assertEquals([$expected, 29.06, 30.0], [$pdf['byRate'], $pdf['amountExcludingVat'], $pdf['amountIncludingVat']], 'le PDF');

		foreach($this->readXml($eSale['invoice']) as $values) {
			$this->assertEquals([$expected, 29.06, 30.0], [$values['byRate'], $values['amountExcludingVat'], $values['amountIncludingVat']], 'les totaux du XML');
		}

		foreach($this->readFormats($eSale['invoice']) as $format => $xmlLines) {
			$this->assertEquals(12, count($xmlLines), $format.' : deux produits, six livraisons');
			$this->assertEquals($ePass['price'], round(array_sum(array_column($xmlLines, 'amount')) + $eSale['vat'], 2), $format.' : les lignes et la TVA font le prix');
		}

	}

	/**
	 * Un centime à un taux qu'aucun produit ne porte en quantité : la facture se refuse, en nommant le taux, au lieu de
	 * partir sans ce centime. Dans les deux sens, la part sans TVA ou la part taxée.
	 */
	public function testRateWithoutQuantityIsRefused(): void {

		$this->setToday();
		$this->setHasVat(TRUE);

		$eProductCarrot = $this->createProduct('Carotte du décor', ['privatePrice' => 3.0, 'vat' => $this->getVat(5.5)]);

		$ePass = $this->subscribe($this->createOffer(['price' => 30.0], [$eProductCarrot['id'] => 1]));
		$eSale = \selling\SaleLib::getById($ePass['sale']['id']);

		foreach([['0', 0.01, 29.99], ['5.5', 29.99, 0.01]] as [$rate, $exempt, $charged]) {

			$eSale['vatByRate'] = $this->getVatByRate([[0.0, $exempt], [5.5, $charged]]);

			try {
				PassLib::getInvoiceContent($eSale);
				$message = NULL;
			} catch(\IntegrityException $e) {
				$message = $e->getMessage();
			}

			$this->assertEquals('Vat rate '.$rate.' carried by vatByRate has no quantity to invoice', $message, 'un centime à '.$rate.' %');

		}

	}

	/**
	 * Une vente sans ligne à zéro ne partage rien, même quand sa ventilation s'écarte du prix de l'abonnement : chaque
	 * produit a une seule ligne, à son taux, et le taux garde le hors taxes de la vente.
	 */
	public function testSaleWithoutZeroRateSharesNothing(): void {

		$ePass = new Pass(['price' => 30.0, 'deliveries' => 6]);

		$cPassProduct = new \Collection([
			new PassProduct(['unitPrice' => 2.0, 'number' => 1.0, 'vatRate' => 5.5]),
			new PassProduct(['unitPrice' => 3.0, 'number' => 1.0, 'vatRate' => 20.0]),
		]);

		foreach([[12.0, 18.0], [12.0, 13.0], [9.0, 18.0]] as [$reduced, $normal]) {

			$this->assertEquals(
				[
					['position' => 0, 'vatRate' => 5.5, 'amount' => \util\AmountUi::fromIncluding($reduced, 5.5), 'quantity' => 6.0],
					['position' => 1, 'vatRate' => 20.0, 'amount' => \util\AmountUi::fromIncluding($normal, 20.0), 'quantity' => 6.0],
				],
				PassLib::getProductAmounts($ePass, $cPassProduct, $this->getVatByRate([[5.5, $reduced], [20.0, $normal]])),
				$reduced.' € à 5,5 % et '.$normal.' € à 20 %'
			);

		}

	}

	/**
	 * L'avoir d'une livraison, sur une souscription à deux taux, nomme chaque produit par son rang sur la finale et non par
	 * celui de sa ligne : l'identifiant de sa ligne au XML le porte, et la comptabilité relit le compte du produit par lui.
	 */
	public function testCreditNoteKeepsProductRank(): void {

		$this->setToday();
		$this->setHasVat(TRUE);

		$eProductTurnip = $this->createProduct('Navet du décor', ['privatePrice' => 6.0, 'vat' => $this->getVat(5.5)]);
		$eProductBeet = $this->createProduct('Betterave du décor', ['privatePrice' => 4.0, 'vat' => $this->getVat(5.5)]);

		$ePass = $this->subscribe($this->createOffer(['price' => 100.0], [$eProductTurnip['id'] => 1, $eProductBeet['id'] => 1]));

		$this->shareSale($ePass['sale'], 33.32, 66.68);
		$this->settle($ePass);

		// Toutes les livraisons : les montants rendus ne se jugent pas ici, seulement les lignes des avoirs émis
		foreach([1, 2, 3, 4, 5, 6] as $position) {
			$this->assertTrue(DeliveryLib::cancel($this->getPosition($ePass, $position)), 'livraison '.$position.' annulée');
		}

		$cDelivery = $this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['creditNote']->notEmpty());

		$this->assertTrue($cDelivery->notEmpty(), 'décor : des avoirs émis');

		foreach($cDelivery as $eDelivery) {

			$eSaleCredit = \selling\SaleLib::getById($eDelivery['creditNote']['id']);

			$this->assertEquals(
				['Navet du décor' => 1, 'Betterave du décor' => 2],
				array_column(PassLib::getCreditNoteContent($eSaleCredit)['lines'], 'rank', 'name'),
				'livraison '.$eDelivery['position'].' : le rang de chaque produit'
			);

			// Le CII seul : l'UBL tire ses lignes d'avoir de la même lecture (`CreditNoteLinesTest`)
			$lines = $this->readCiiLines($this->buildCii(...$this->getElectronic($eSaleCredit['invoice'])))['lines'];

			$this->assertEquals(
				['Navet du décor 1', 'Betterave du décor 2'],
				array_values(array_unique(array_map(fn(int|string $id) => $lines[$id]['name'].' '.explode('-', (string)$id)[1], array_keys($lines)))),
				'livraison '.$eDelivery['position'].', CII : le rang de chaque produit'
			);

		}

	}

	/**
	 * Tous les partages d'un prix entre la TVA et la franchise, sur quatre produits à 5,5 %, 20 % et zéro : chaque taux
	 * retrouve son hors taxes au centime, rien n'est négatif, les lignes de chaque produit refont sa quantité, et le
	 * produit à zéro garde son prix.
	 */
	public function testEachRateKeepsItsAmount(): void {

		$ePass = new Pass(['price' => 47.13, 'deliveries' => 10]);

		$cPassProduct = new \Collection(array_map(fn(array $values) => new PassProduct([
			'unitPrice' => $values[0],
			'number' => $values[1],
			'vatRate' => $values[2],
		]), [[2.7, 1.5, 5.5], [4.0, 2.0, 20.0], [1.9, 1.0, 0.0], [3.4, 2.0, 5.5]]));

		$totals = PassLib::getTotals($ePass, $cPassProduct);
		$byRate = ['5.5' => round($totals[0] + $totals[3], 2), '20' => $totals[1]];

		foreach([0.0, 0.01, 0.17, 1 / 3, 0.5, 0.83, 0.99, 1.0] as $share) {

			$vatByRate = [];
			$exempt = $totals[2];

			foreach($byRate as $rate => $total) {

				$exemptRate = round($total * $share, 2);
				$exempt = round($exempt + $exemptRate, 2);

				if($exemptRate < $total) {
					$amount = round($total - $exemptRate, 2);
					$vatByRate[] = ['vatRate' => (float)$rate, 'amount' => $amount, 'amountExcludingVat' => \util\AmountUi::fromIncluding($amount, (float)$rate)];
				}

			}

			$vatByRate[] = ['vatRate' => 0.0, 'amount' => $exempt, 'amountExcludingVat' => $exempt];

			$lines = PassLib::getProductAmounts($ePass, $cPassProduct, $vatByRate);

			foreach($vatByRate as ['vatRate' => $vatRate, 'amountExcludingVat' => $amount]) {
				$this->assertEquals($amount, round(array_sum(array_column(array_filter($lines, fn(array $line) => $line['vatRate'] === $vatRate), 'amount')), 2), 'part sans TVA '.round($share, 2).' : le taux '.$vatRate.' %');
			}

			$this->assertTrue(min(array_column($lines, 'amount')) >= 0.0, 'part sans TVA '.round($share, 2).' : aucun montant négatif');

			$this->assertEquals([$totals[2]], array_values(array_column(array_filter($lines, fn(array $line) => $line['position'] === 2), 'amount')), 'part sans TVA '.round($share, 2).' : le produit à zéro garde son prix, sans prendre celui des autres');

			foreach([0, 1, 2, 3] as $position) {
				$linesProduct = array_values(array_filter($lines, fn(array $line) => $line['position'] === $position));
				$this->assertEquals([15.0, 20.0, 10.0, 20.0][$position], round(array_sum(array_column($linesProduct, 'quantity')), 2), 'part sans TVA '.round($share, 2).' : le produit '.$position.' en entier');
			}

		}

	}

	/**
	 * La souscription pas encore réglée, ventilée entre zéro et le taux de ses produits. Sans Lib : aucun geste du
	 * produit n'écrit encore cette vente, que le détail d'une finale doit savoir lire.
	 */
	private function shareSale(\selling\Sale $eSale, float $exempt, float $charged): void {

		$cItem = \selling\Item::model()
			->select(\selling\Item::model()->getProperties())
			->whereSale($eSale)
			->getCollection();

		foreach($cItem as $eItem) {

			$price = ($eItem['vatRate'] === 0.0) ? $exempt : $charged;

			\selling\Item::model()
				->whereId($eItem)
				->update(['unitPrice' => $price, 'price' => $price, 'netPriceIncludingVat' => $price, 'netPriceExcludingVat' => \util\AmountUi::fromIncluding($price, $eItem['vatRate'])]);

		}

		if($cItem->contains(fn(\selling\Item $eItem) => $eItem['vatRate'] === 0.0) === FALSE) {

			$eItem = $cItem->first();
			$eItem->offsetUnset('id');

			$eItem->merge([
				'unitPrice' => $exempt,
				'price' => $exempt,
				'netPriceIncludingVat' => $exempt,
				'netPriceExcludingVat' => $exempt,
				'vatRate' => 0.0,
				'vatCode' => \selling\Item::E,
			]);

			\selling\Item::model()->insert($eItem);

		}

		\selling\SaleLib::recalculate(\selling\SaleLib::getById($eSale['id']));

	}

	// La souscription réglée en entier, qui reçoit sa finale
	private function settle(Pass $ePass): \selling\Sale {

		$eMethod = \payment\MethodLib::getForManualPayment($this->eStructure, new \selling\Customer())->first();

		\payment\PaymentTransactionLib::addCollection(\selling\SaleLib::getById($ePass['sale']['id']), new \Collection([new \payment\Payment([
			'structure' => $this->eStructure,
			'method' => $eMethod,
			'methodName' => $eMethod['name'],
			'amountIncludingVat' => $ePass['price'],
			'status' => \payment\Payment::PAID,
			'updatable' => FALSE,
			'paidAt' => \Clock::date(),
		])]));

		return \selling\SaleLib::getById($ePass['sale']['id']);

	}

	/** La ventilation d'une vente, de ses montants toutes taxes comprises par taux. */
	private function getVatByRate(array $amounts): array {
		return array_map(fn(array $values) => [
			'vatRate' => $values[0],
			'amount' => $values[1],
			'amountExcludingVat' => \util\AmountUi::fromIncluding($values[1], $values[0]),
		], $amounts);
	}

	private function getPosition(Pass $ePass, int $position): Delivery {
		return $this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] === $position)->first();
	}

	/** Le prix et le taux de chaque article de la vente. */
	private function getPrices(\selling\Sale $eSale): array {
		return array_values(array_map(fn(array $item) => [(float)$item['price'], (float)$item['vatRate']], $this->getItems($eSale)->getArrayCopy()));
	}

	/** Les lignes du CII et de l'UBL de la facture, par identifiant. */
	private function readFormats(\selling\Invoice $eInvoice): array {

		[$eStructure, $eInvoice] = $this->getElectronic($eInvoice);

		return [
			'CII' => $this->readCiiLines($this->buildCii($eStructure, $eInvoice))['lines'],
			'UBL' => $this->readUblLines($this->buildUbl($eStructure, $eInvoice))['lines'],
		];

	}

}
?>
