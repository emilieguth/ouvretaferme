<?php
namespace pass;

/**
 * Les avoirs d'une souscription rendent ensemble la base et la taxe de la finale, taux par taux : chacun prend la base de
 * son montant cumulé, lui compris, moins celles des avoirs d'avant, et le dernier le reste de la finale
 * (`PassLib::getCreditNoteVat()`, posée par `PassLib::refund()`). Le montant toutes taxes comprises de chaque avoir ne
 * change pas, et sa taxe reste à un centime au plus de sa base multipliée par le taux. Sa facture et son PDF portent le
 * même partage que sa vente.
 *
 * Le décor : une salade à 20 %, quatre euros la livraison. Six livraisons font 24,00 € TTC, 20,00 € hors taxes et 4,00 €
 * de taxe à la finale.
 *
 * Lancement : dev/test package=pass file=CreditNoteClosing
 */
class CreditNoteClosingTest extends InvoiceContentFixtureTest {

	/**
	 * Une offre à rythme annulée livraison par livraison. Les cumuls de 4, 8, 12, 16 et 20 € font 3,33, 6,67, 10,00, 13,33
	 * et 16,67 € hors taxes, d'où les bases 3,33, 3,34, 3,33, 3,33 et 3,34 €, et le sixième prend le reste de la finale,
	 * 3,33 €. Avant cette règle, chaque avoir arrondissait sa base seul : six fois 3,33 €, 19,98 € pour 20,00 €.
	 */
	public function testSixCreditNotes(): void {

		$this->setToday();

		$ePass = $this->subscribe($this->createOffer(['price' => 24.0], [$this->getProductContent()['id'] => 1]), $this->getPaid(\Clock::date()));

		$cSale = new \Collection();

		foreach([1, 2, 3, 4, 5, 6] as $position) {
			$cSale[] = $this->cancel($ePass, $position);
		}

		$this->assertEquals([
			[-3.33, -0.67, -4.0],
			[-3.34, -0.66, -4.0],
			[-3.33, -0.67, -4.0],
			[-3.33, -0.67, -4.0],
			[-3.34, -0.66, -4.0],
			[-3.33, -0.67, -4.0],
		], $this->getSplits($cSale, 20.0), 'la base et la taxe de chaque avoir, au même montant');

		$this->assertEquals([-20.0, -4.0, -24.0], $this->getSums($cSale, 20.0), 'les six reprennent la finale');
		$this->assertEquals($this->getSplit(\selling\SaleLib::getById($ePass['sale']['id']), 20.0), [20.0, 4.0, 24.0], 'témoin : la finale');

		foreach($cSale as $eSale) {

			$this->assertDocuments($eSale, 'avoir #'.$eSale['id']);
			$this->assertOneCent($eSale);

		}

	}

	/**
	 * Résilié après trois avoirs, l'abonnement reçoit un avoir des trois livraisons qui restaient : il prend la base du
	 * cumul, 24,00 €, soit celle de la finale, moins les 10,00 € des trois premiers.
	 */
	public function testCanceledAfterThree(): void {

		$this->setToday();

		$ePass = $this->subscribe($this->createOffer(['price' => 24.0], [$this->getProductContent()['id'] => 1]), $this->getPaid(\Clock::date()));

		$cSale = new \Collection();

		foreach([1, 2, 3] as $position) {
			$cSale[] = $this->cancel($ePass, $position);
		}

		$this->assertTrue(PassLib::cancel(new Pass(['id' => $ePass['id'], 'canceledReason' => 'Déménagement', 'cancelEnd' => 0])), 'résilié');

		$eSaleCanceled = $this->getCreditNote($ePass, 4);

		$this->assertTrue($eSaleCanceled->is($this->getCreditNote($ePass, 6)), 'témoin : un seul avoir pour les trois dernières livraisons');

		$cSale[] = $eSaleCanceled;

		$this->assertEquals([-10.0, -2.0, -12.0], $this->getSplit($eSaleCanceled, 20.0), 'l\'avoir de la résiliation');
		$this->assertEquals([-20.0, -4.0, -24.0], $this->getSums($cSale, 20.0), 'les quatre reprennent la finale');

		$this->assertDocuments($eSaleCanceled, 'avoir de la résiliation');

	}

	/**
	 * Un carnet sans date, dix euros en trois livraisons de 3,33, 3,33 et 3,34 €. Les cumuls de 3,33 et 6,66 € font 2,78
	 * et 5,55 € hors taxes, et la finale 8,33 € : les bases 2,78, 2,77 et 2,78 €, les taxes 0,55, 0,56 et 0,56 €. Les deux
	 * premières sont le centime que la règle admet, 2,78 × 0,2 = 0,556 et 2,77 × 0,2 = 0,554.
	 */
	public function testBook(): void {

		$this->setToday();

		$ePass = $this->subscribeBook(10.0, 3);

		$cSale = new \Collection();

		foreach([1, 2, 3] as $position) {
			$cSale[] = $this->cancel($ePass, $position);
		}

		$this->assertEquals([
			[-2.78, -0.55, -3.33],
			[-2.77, -0.56, -3.33],
			[-2.78, -0.56, -3.34],
		], $this->getSplits($cSale, 20.0), 'la base et la taxe de chaque avoir');

		$this->assertEquals([-8.33, -1.67, -10.0], $this->getSums($cSale, 20.0), 'les trois reprennent la finale');

		foreach($cSale as $eSale) {
			$this->assertDocuments($eSale, 'avoir #'.$eSale['id']);
			$this->assertOneCent($eSale);
		}

	}

	/**
	 * Une livraison faite garde sa part de la finale, et rien ne solde tant qu'elle reste faite. Remise à livrer puis
	 * annulée, elle compte : son avoir solde la finale.
	 */
	public function testDoneThenCanceled(): void {

		$this->setToday();

		$ePass = $this->subscribeBook(24.0, 6);

		$this->assertTrue(DeliveryLib::done($this->getPosition($ePass, 1)), 'la première faite');

		$cSale = new \Collection();

		foreach([2, 3, 4, 5, 6] as $position) {
			$cSale[] = $this->cancel($ePass, $position);
		}

		$this->assertEquals([-16.67, -3.33, -20.0], $this->getSums($cSale, 20.0), 'les cinq avoirs, la base de leur cumul : la livraison faite garde 3,33 € et 0,67 €');

		$this->assertTrue(DeliveryLib::undo($this->getPosition($ePass, 1)), 'la première remise à livrer');

		$eSaleLast = $this->cancel($ePass, 1);
		$cSale[] = $eSaleLast;

		$this->assertEquals([-3.33, -0.67, -4.0], $this->getSplit($eSaleLast, 20.0), 'puis annulée, son avoir prend le reste de la finale');
		$this->assertEquals([-20.0, -4.0, -24.0], $this->getSums($cSale, 20.0), 'les six reprennent la finale');

	}

	// Une structure non assujettie : la taxe reste nulle, la base suit le montant
	public function testWithoutVat(): void {

		$hasVat = $this->eStructure->conf()['hasVat'];

		$this->setHasVat(FALSE);

		try {

			$this->setToday();

			$ePass = $this->subscribeBook(10.0, 3);

			$cSale = new \Collection();

			foreach([1, 2, 3] as $position) {
				$cSale[] = $this->cancel($ePass, $position);
			}

			$this->assertEquals([[-3.33, 0.0, -3.33], [-3.33, 0.0, -3.33], [-3.34, 0.0, -3.34]], $this->getSplits($cSale, 0.0), 'sans taxe');

		}
		finally {
			$this->eStructure->conf()['hasVat'] = $hasVat;
		}

	}

	/**
	 * Une seule vente de 11,03 € à 5,5 %, facturée à un particulier. L'article arrondit son prix net à quatre décimales,
	 * 11,03 / 1,055 = 10,4549… soit 10,4550, puis la vente au centime : 10,46 € hors taxes et 0,57 € de taxe, quand le
	 * montant toutes taxes comprises ramené d'un coup donne 10,45 € et 0,58 €.
	 * - Hors abonnement, la facture garde ce second partage, recalculé sur les ventes (`InvoiceLib::getTotalsBySales()`).
	 * - La finale d'un abonnement prend celui de sa vente, que ses avoirs reprennent : sa facture, réglée à la
	 *   souscription, reste réglée, au même montant, ni trop-perçue ni payée en partie.
	 */
	public function testInvoiceOfASingleSale(): void {

		$this->setToday();

		$eProduct = $this->createProduct('Panier à 11,03 €', ['privatePrice' => 11.03, 'vat' => $this->getVat(5.5)]);

		$eSale = $this->createSale();
		$this->createItem($eSale, $eProduct, unitPrice: 11.03);
		$eSale = \selling\SaleLib::getById($eSale['id']);

		$this->assertEquals([10.46, 0.57, 11.03], $this->getSplit($eSale, 5.5), 'témoin : la vente hors abonnement');

		$cSale = \selling\SaleLib::getAcceptedForInvoice($eSale['customer'], [$eSale['id']]);

		$eInvoice = new \selling\Invoice([
			'structure' => $eSale['structure'],
			'customer' => $eSale['customer'],
			'deposits' => [],
			'paymentDepositAmount' => NULL,
			'nature' => NULL,
			'organic' => FALSE,
			'conversion' => FALSE,
			'date' => \Clock::date(),
		]);

		\selling\InvoiceLib::fillFinalForCreate($eInvoice, $cSale);

		$this->assertEquals(\selling\Customer::PRIVATE, $eInvoice['customer']['type'], 'témoin : un particulier');
		$this->assertEquals([10.45, 0.58, 11.03], [$eInvoice['priceExcludingVat'], $eInvoice['vat'], $eInvoice['priceIncludingVat']], 'hors abonnement, la facture recalcule le partage sur le montant de la vente');

		$eOffer = $this->createOffer(['type' => Offer::COUNT, 'deliveries' => 3, 'price' => 11.03], [$eProduct['id'] => 1]);
		$ePass = $this->subscribe($eOffer, ['startAt' => NULL] + $this->getPaid(\Clock::date()));

		$eSaleSubscription = \selling\SaleLib::getById($ePass['sale']['id']);
		$eInvoiceSubscription = \selling\InvoiceLib::getById($eSaleSubscription['invoice']['id']);

		$this->assertEquals([10.46, 0.57, 11.03], $this->getSplit($eSaleSubscription, 5.5), 'témoin : la vente de la souscription');
		$this->assertEquals([10.46, 0.57, 11.03], [$eInvoiceSubscription['priceExcludingVat'], $eInvoiceSubscription['vat'], $eInvoiceSubscription['priceIncludingVat']], 'la finale porte le partage de sa vente');
		$this->assertEquals(\selling\Invoice::PAID, $eInvoiceSubscription['paymentStatus'], 'la finale réglée reste réglée');
		$this->assertEquals(\selling\Sale::PAID, $eSaleSubscription['paymentStatus'], 'sa vente aussi');

	}

	/**
	 * La règle seule, sur des ventilations posées : deux taux dont l'avoir ne rend qu'un, un avoir qui solde un taux et pas
	 * l'autre, et un professionnel, dont le montant est hors taxes et dont seule la taxe suit le cumul.
	 */
	public function testRule(): void {

		$subscription = [
			$this->getVatByRate(5.5, 21.10, 20.0, 1.10),
			$this->getVatByRate(20.0, 8.0, 6.67, 1.33),
		];

		$this->assertEquals(['5.5' => 0.55], PassLib::getCreditNoteVat(\selling\Sale::INCLUDING, $subscription, [], [
			$this->getVatByRate(5.5, -10.55, -10.0, -0.55),
		]), 'un taux que l\'avoir ne rend pas n\'est ni lu ni rendu');

		$this->assertEquals(['5.5' => 0.52, '20' => 0.66], PassLib::getCreditNoteVat(\selling\Sale::INCLUDING, $subscription, [
			[$this->getVatByRate(5.5, -10.55, -10.0, -0.55), $this->getVatByRate(20.0, -4.0, -3.33, -0.67)],
		], [
			$this->getVatByRate(5.5, -10.0, -9.48, -0.52),
			$this->getVatByRate(20.0, -4.0, -3.33, -0.67),
		]), 'le taux de 20 % soldé, à 6,67 - 3,33 = 3,34 € de base, celui de 5,5 % à la base de son cumul, 20,55 / 1,055 = 19,4786… soit 19,48 €, moins 10,00 €');

		$subscriptionPro = [$this->getVatByRate(20.0, 20.0, 20.0, 4.0, 24.0)];
		$before = [];
		$vats = [];

		foreach([6.67, 6.67, 6.66] as $amount) {

			$vat = PassLib::getCreditNoteVat(\selling\Sale::EXCLUDING, $subscriptionPro, $before, [$this->getVatByRate(20.0, -$amount, -$amount, 0.0)])['20'];

			$vats[] = $vat;
			$before[] = [$this->getVatByRate(20.0, -$amount, -$amount, -$vat)];

		}

		$this->assertEquals([1.33, 1.34, 1.33], $vats, 'un professionnel : la taxe de 1,334, 2,668 puis celle de la finale');

	}

	/**
	 * Sur des contrats tirés au hasard, de 2 à 200 livraisons, à trois taux, chaque avoir se lit comme l'avoir réel : aucun
	 * ne change de signe, chacun reste à un centime au plus de sa base multipliée par le taux, et ensemble ils rendent la
	 * finale, dont la base est celle d'une ligne de la vente, arrondie à quatre décimales puis au centime
	 * (`\selling\ItemLib::recalculateNetPricing()`). Aucune garde n'a donc à retenir un reste de l'autre signe.
	 */
	public function testDraws(): void {

		mt_srand(26);

		$worst = 0;

		for($draw = 0; $draw < 3000; $draw++) {

			$deliveries = [2, 3, 6, 12, 52, 200][mt_rand(0, 5)];
			$vatRate = [5.5, 10.0, 20.0][mt_rand(0, 2)];
			$taxes = (mt_rand(0, 3) === 0) ? \selling\Sale::EXCLUDING : \selling\Sale::INCLUDING;
			$total = mt_rand($deliveries * 100, $deliveries * 5000);

			if($taxes === \selling\Sale::INCLUDING) {
				$excludingVat = (int)round(round(round($total / 100 / (1 + $vatRate / 100), 4), 2) * 100);
				$subscription = [$this->getVatByRate($vatRate, $total / 100, $excludingVat / 100, ($total - $excludingVat) / 100)];
			} else {
				$vat = (int)round(round($total * $vatRate / 100 / 100, 4) * 100);
				$subscription = [$this->getVatByRate($vatRate, $total / 100, $total / 100, $vat / 100, ($total + $vat) / 100)];
			}

			$each = intdiv($total, $deliveries);
			$before = [];
			$sums = [0, 0];

			for($position = 1; $position <= $deliveries; $position++) {

				$amount = ($position === $deliveries) ? $total - $each * ($deliveries - 1) : $each;

				$vat = (int)round(PassLib::getCreditNoteVat($taxes, $subscription, $before, [$this->getVatByRate($vatRate, -$amount / 100, 0.0, 0.0)])[(string)$vatRate] * 100);
				$base = ($taxes === \selling\Sale::INCLUDING) ? $amount - $vat : $amount;

				$label = $deliveries.' livraisons de '.($total / 100).' € à '.$vatRate.' % ('.$taxes.'), avoir '.$position;

				$this->assertTrue($base >= 0 and $vat >= 0, $label.' : ni base ni taxe de l\'autre signe');

				$worst = max($worst, abs($vat - (int)round($base * $vatRate / 100)));

				$sums[0] += $base;
				$sums[1] += $vat;
				$before[] = [$this->getVatByRate($vatRate, -$amount / 100, -$base / 100, -$vat / 100)];

			}

			$this->assertEquals([(int)round($subscription[0]['amountExcludingVat'] * 100), (int)round($subscription[0]['vat'] * 100)], $sums, $deliveries.' livraisons de '.($total / 100).' € à '.$vatRate.' % ('.$taxes.') : la finale');

		}

		$this->assertEquals(1, $worst, 'au plus un centime de la base multipliée par le taux');

	}

	private function getVatByRate(float $vatRate, float $amount, float $amountExcludingVat, float $vat, ?float $amountIncludingVat = NULL): array {

		return [
			'vatRate' => $vatRate,
			'amount' => $amount,
			'amountExcludingVat' => $amountExcludingVat,
			'amountIncludingVat' => $amountIncludingVat ?? $amount,
			'vat' => $vat,
		];

	}

	/**
	 * La facture de l'avoir porte le partage de sa vente, et son PDF aussi, au même signe : la facture d'un particulier ne
	 * le recalcule pas sur son seul montant (`\selling\InvoiceLib::getTotalsBySales()`).
	 */
	private function assertDocuments(\selling\Sale $eSale, string $label): void {

		$eInvoice = \selling\InvoiceLib::getById($eSale['invoice']['id']);

		foreach($eSale['vatByRate'] as $vatByRate) {

			$vatByRateInvoice = array_find($eInvoice['vatByRate'], fn(array $vatByRateInvoice) => (float)$vatByRateInvoice['vatRate'] === (float)$vatByRate['vatRate']);

			$this->assertEquals([$vatByRate['amount'], $vatByRate['vat']], [$vatByRateInvoice['amount'], $vatByRateInvoice['vat']], $label.' : la facture, au taux de '.$vatByRate['vatRate'].' %');

		}

		$this->assertEquals([$eSale['priceExcludingVat'], $eSale['vat'], $eSale['priceIncludingVat']], [$eInvoice['priceExcludingVat'], $eInvoice['vat'], $eInvoice['priceIncludingVat']], $label.' : les totaux de la facture');

		$pdf = $this->readPdf($this->render($eInvoice));

		foreach($eSale['vatByRate'] as $vatByRate) {
			$this->assertEquals(['amount' => $vatByRate['amountExcludingVat'], 'vat' => $vatByRate['vat']], $pdf['byRate'][(string)(float)$vatByRate['vatRate']], $label.' : le PDF, au taux de '.$vatByRate['vatRate'].' %');
		}

	}

	// Un centime au plus entre la taxe de l'avoir et sa base multipliée par le taux
	private function assertOneCent(\selling\Sale $eSale): void {

		foreach($eSale['vatByRate'] as $vatByRate) {
			$this->assertTrue(abs(round($vatByRate['amountExcludingVat'] * $vatByRate['vatRate'] / 100, 2) - $vatByRate['vat']) <= 0.0100001, 'avoir #'.$eSale['id'].' : un centime au plus de base × taux');
		}

	}

	private function getSplits(\Collection $cSale, float $vatRate): array {
		$splits = [];

		foreach($cSale as $eSale) {
			$splits[] = $this->getSplit($eSale, $vatRate);
		}

		return $splits;
	}

	// La base, la taxe et le montant toutes taxes comprises de la vente à un taux
	private function getSplit(\selling\Sale $eSale, float $vatRate): array {

		$vatByRate = array_find($eSale['vatByRate'], fn(array $vatByRate) => (float)$vatByRate['vatRate'] === $vatRate);

		return [$vatByRate['amountExcludingVat'], $vatByRate['vat'], $vatByRate['amountIncludingVat']];

	}

	private function getSums(\Collection $cSale, float $vatRate): array {

		$sums = [0.0, 0.0, 0.0];

		foreach($cSale as $eSale) {
			foreach($this->getSplit($eSale, $vatRate) as $index => $amount) {
				$sums[$index] = round($sums[$index] + $amount, 2);
			}
		}

		return $sums;

	}

	// Un carnet sans date de `$deliveries` livraisons d'une salade à 20 %, réglé à la souscription
	private function subscribeBook(float $price, int $deliveries): Pass {

		$eOffer = $this->createOffer(['type' => Offer::COUNT, 'deliveries' => $deliveries, 'price' => $price], [$this->getProductContent()['id'] => 1]);

		return $this->subscribe($eOffer, ['startAt' => NULL] + $this->getPaid(\Clock::date()));

	}

	private function getPosition(Pass $ePass, int $position): Delivery {
		return $this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] === $position)->first();
	}

	// La livraison annulée, et l'avoir qui la rend
	private function cancel(Pass $ePass, int $position): \selling\Sale {

		$this->assertTrue(DeliveryLib::cancel($this->getPosition($ePass, $position)), 'livraison '.$position.' annulée');

		return $this->getCreditNote($ePass, $position);

	}

	private function getCreditNote(Pass $ePass, int $position): \selling\Sale {
		return \selling\SaleLib::getById($this->getPosition($ePass, $position)['creditNote']['id']);
	}

}
?>
