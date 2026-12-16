<?php
namespace pass;

/**
 * L'avoir des livraisons d'un abonnement désigne ce qu'il retire (CGI, art. 289, I, 5) : chaque produit avec sa quantité, son
 * prix unitaire et son montant hors taxes, et les livraisons annulées par leur date prévue
 * (`PassLib::getCreditNoteContent()`, rendu par `InvoiceUi` dans `\selling\PdfUi`). Ce qui est éprouvé :
 * - le partage du hors taxes d'un avoir entre les produits (`PassLib::getCreditNoteAmounts()`), sur des valeurs posées
 *   à la main, puis par les gestes qui annulent une livraison ou résilient un abonnement ;
 * - un avoir rend toujours les mêmes montants, quels que soient les avoirs et les livraisons qui le suivent ;
 * - les totaux du PDF, du CII et de l'UBL d'un même avoir, égaux au centime.
 *
 * Le contrat qui sert de fil vaut 25 € TTC, trois livraisons d'un produit à 4 €, d'un autre à 4 € et d'un troisième à 6 €,
 * tous à 5,5 %. Parts du prix : 25 × 4 / 14 = 7,1428… soit 7,14 € deux fois, et le reste, 10,72 €. Hors taxes, 25 / 1,055
 * = 23,6966… soit 23,70 €, dont 7,14 × 23,70 / 25 = 6,7687… soit 6,76 € deux fois, et le reste, 10,18 €. Les livraisons
 * valent 8,33 €, 8,33 € et 8,34 €. Chaque avoir prend la base de son cumul (`PassLib::getCreditNoteVat()`) : 8,33 / 1,055
 * = 7,8957… soit 7,90 €, 16,66 / 1,055 = 15,7914… soit 15,79 €, dont 7,89 € au deuxième, et le troisième le reste de la
 * finale, 7,91 € : 23,70 € pour les trois avoirs, le hors taxes de la finale.
 *
 * Le jour du test est le dernier jour facturé de la structure, ou aujourd'hui, et jamais un mardi, jour des livraisons
 * de l'offre du décor.
 *
 * Lancement : dev/test package=pass file=CreditNoteContent
 */
class CreditNoteContentTest extends InvoiceContentFixtureTest {

	/**
	 * Chaque avoir du contrat, du premier au dernier. Les trois derniers cas ne viennent pas d'un contrat : deux exercent
	 * les gardes de l'avoir qui solde, et le dernier un produit dont la part tombe juste, 50 × 2 / 100, qui ne reçoit pas
	 * de centime même quand il lui en manque le plus au cumul.
	 */
	public function testAmounts(): void {

		foreach([
			'25 €, dans l\'ordre' => [[6.76, 6.76, 10.18], 25.0, [
				[7.90, 8.33, [2.26, 2.25, 3.39]],
				[7.90, 8.33, [2.25, 2.26, 3.39]],
				[7.91, 8.34, [2.25, 2.25, 3.41]],
			]],
			'25 €, la dernière livraison d\'abord' => [[6.76, 6.76, 10.18], 25.0, [
				[7.91, 8.34, [2.26, 2.25, 3.40]],
				[7.90, 8.33, [2.25, 2.26, 3.39]],
				[7.90, 8.33, [2.25, 2.25, 3.40]],
			]],
			'25 €, une livraison faite, rien ne solde' => [[6.76, 6.76, 10.18], 25.0, [
				[7.90, 8.33, [2.26, 2.25, 3.39]],
				[7.91, 8.34, [2.25, 2.26, 3.40]],
			]],
			'25 €, en un seul avoir' => [[6.76, 6.76, 10.18], 25.0, [
				[23.70, 25.0, [6.76, 6.76, 10.18]],
			]],
			'60 €, un premier avoir d\'un autre partage' => [[21.86, 18.58, 16.43], 60.0, [
				[9.57, 10.10, [3.68, 3.13, 2.76]],
				[47.30, 49.90, [18.18, 15.45, 13.67]],
			]],
			'60 €, quatre livraisons sur six' => [[21.86, 18.58, 16.43], 60.0, [
				[37.91, 40.0, [14.57, 12.39, 10.95]],
			]],
			'3,25 €, chaque part du prorata tombe juste à l\'avoir qui solde' => [[0.72, 2.36], 3.25, [
				[1.55, 1.63, [0.36, 1.19]],
				[1.54, 1.62, [0.36, 1.18]],
			]],
			'un produit déjà au centime supérieur' => [[0.05, 0.03, 0.05], 0.07, [
				[0.06, 0.06, [0.02, 0.02, 0.02]],
				[0.01, 0.01, [0.01, 0.0, 0.0]],
			]],
			'plus de centimes dus que l\'avoir qui solde n\'en a' => [[0.05, 0.51, 0.04, 0.43, 0.50, 0.04], 0.22, [
				[0.02, 0.02, NULL],
				[0.07, 0.07, NULL],
				[0.03, 0.03, NULL],
				[0.04, 0.04, NULL],
				[0.04, 0.04, NULL],
				[0.02, 0.02, [0.0, 0.01, 0.0, 0.01, 0.0, 0.0]],
			]],
			'une part qui tombe juste' => [[0.50, 0.25, 0.25], 1.06, [
				[0.03, 0.03, [0.01, 0.01, 0.01]],
				[0.02, 0.02, [0.01, 0.01, 0.0]],
			]],
		] as $case => [$amounts, $amountIncludingVat, $steps]) {

			$creditNotes = [];

			foreach($steps as $position => [$creditExcludingVat, $creditIncludingVat, $expected]) {

				$creditNotes[] = ['amountExcludingVat' => $creditExcludingVat, 'amount' => $creditIncludingVat];
				$shares = PassLib::getCreditNoteAmounts($amounts, $amountIncludingVat, $creditNotes);

				if($expected !== NULL) {
					$this->assertEquals($expected, $shares, $case.', avoir '.($position + 1));
				}

				$this->assertEquals($creditExcludingVat, round(array_sum($shares), 2), $case.', avoir '.($position + 1).' : la somme des produits');
				$this->assertTrue(min($shares) >= 0.0, $case.', avoir '.($position + 1).' : aucune part négative');

			}

		}

		// Les clés des produits reviennent telles quelles : celles d'un taux ne se suivent pas dans le contenu
		$this->assertEquals([1 => 6.76, 4 => 6.76, 5 => 10.18], PassLib::getCreditNoteAmounts([1 => 6.76, 4 => 6.76, 5 => 10.18], 25.0, [['amountExcludingVat' => 23.70, 'amount' => 25.0]]), 'les clés');

	}

	/**
	 * 2 000 € TTC, 200 livraisons d'un contenu à 5,40, 3,00 et 4,50 €, tout à 5,5 %, annulées une à une. La finale porte
	 * 1 895,73 € hors taxes. Les deux cents avoirs de 10 € sont posés à 9,48 € hors taxes chacun, 1 896,00 €, comme
	 * avant que chaque avoir prenne la base de son cumul (`PassLib::getCreditNoteVat()`) : chaque produit revient à sa part
	 * de ce montant-là, et non de celui de la finale.
	 */
	public function testTwoHundredDeliveries(): void {

		$amounts = [793.55, 440.86, 661.32];

		$creditNotes = [];
		$removed = [0.0, 0.0, 0.0];

		// Le plus grand écart d'un produit à sa part d'un avoir, des 199 premiers puis du dernier
		$gaps = ['courant' => 0.0, 'dernier' => 0.0];
		$sums = [];
		$minimum = 0.0;

		for($position = 1; $position <= 200; $position++) {

			$creditNotes[] = ['amountExcludingVat' => 9.48, 'amount' => 10.0];
			$shares = PassLib::getCreditNoteAmounts($amounts, 2000.0, $creditNotes);

			$sums[] = round(array_sum($shares), 2);
			$minimum = min($minimum, ...$shares);

			$case = ($position === 200) ? 'dernier' : 'courant';

			foreach($shares as $key => $share) {
				$removed[$key] = round($removed[$key] + $share, 2);
				$gaps[$case] = max($gaps[$case], abs($share - $amounts[$key] * 9.48 / 1895.73));
			}

		}

		$this->assertEquals([793.66, 440.92, 661.42], $removed, 'chaque produit à sa part des 1 896,00 € des avoirs');
		$this->assertEquals([9.48], array_values(array_unique($sums)), 'chaque avoir fait sa base');
		$this->assertEquals(0.0, $minimum, 'aucune part négative');
		$this->assertTrue($gaps['courant'] < 0.01, 'moins d\'un centime par produit à chaque avoir');
		$this->assertTrue($gaps['dernier'] < 0.02, 'moins de deux centimes sur le dernier');

	}

	/**
	 * Le contrat de 25 € annulé livraison par livraison. Le prix unitaire est celui de la finale, 6,76 / 3 = 2,2533 € et
	 * 10,18 / 3 = 3,3933 €, à chaque avoir : aucun produit ne s'en écarte de plus d'un centime.
	 */
	public function testCanceledOneByOne(): void {

		$this->setToday();

		$ePass = $this->subscribeCount(25.0);

		$this->assertEquals([6.76, 6.76, 10.18], array_column(PassLib::getInvoiceContent(\selling\SaleLib::getById($ePass['sale']['id']))['lines'], 'amount'), 'témoin : les produits de la finale');

		$contents = [];

		foreach([1, 2, 3] as $position) {
			$contents[$position] = PassLib::getCreditNoteContent($this->cancel($ePass, $position));
		}

		$this->assertEquals([[-1.0, 2.2533, -2.26, 5.5], [-1.0, 2.2533, -2.25, 5.5], [-1.0, 3.3933, -3.39, 5.5]], $this->getLines($contents[1]), 'premier avoir');
		$this->assertEquals([[-1.0, 2.2533, -2.25, 5.5], [-1.0, 2.2533, -2.25, 5.5], [-1.0, 3.3933, -3.39, 5.5]], $this->getLines($contents[2]), 'deuxième avoir');
		$this->assertEquals([[-1.0, 2.2533, -2.25, 5.5], [-1.0, 2.2533, -2.26, 5.5], [-1.0, 3.3933, -3.40, 5.5]], $this->getLines($contents[3]), 'troisième avoir, qui solde');

		$this->assertEquals([-7.90, -7.89, -7.91], array_values(array_map(fn(array $content) => $content['amount'], $contents)), 'le hors taxes de chaque avoir');

		foreach([1, 2, 3] as $position) {
			$this->assertEquals($this->getLines($contents[$position]), $this->getLines(PassLib::getCreditNoteContent($this->getCreditNote($ePass, $position))), 'avoir '.$position.' relu après les trois');
		}

	}

	/**
	 * Le prix de la finale tient jusqu'à un centime d'écart, compris : 11 € en trois livraisons font 2,97 € hors taxes au
	 * deuxième produit, soit 0,99 € l'un, et ses avoirs rendent 0,99, 0,98 puis 1,00 €.
	 */
	public function testPriceKeptToTheCent(): void {

		$this->setToday();

		$ePass = $this->subscribeCount(11.0);

		foreach([1 => -0.99, 2 => -0.98, 3 => -1.0] as $position => $amount) {
			$this->assertEquals([-1.0, 0.99, $amount, 5.5], $this->getLines(PassLib::getCreditNoteContent($this->cancel($ePass, $position)))[1], 'avoir '.$position);
		}

	}

	/**
	 * La première livraison faite, les deux autres annulées : rien ne solde. Remise à livrer puis annulée, son avoir solde
	 * le contrat, et ceux d'avant gardent leurs montants. Les avoirs de 8,33 € et 8,34 € prennent 7,90 € chacun, la base de
	 * leur cumul, 16,67 / 1,055 = 15,8009… soit 15,80 €, et le dernier le reste de la finale, 7,90 €.
	 */
	public function testDoneThenCanceled(): void {

		$this->setToday();

		$ePass = $this->subscribeCount(25.0);

		$this->assertTrue(DeliveryLib::done($this->getPosition($ePass, 1)), 'la première faite');

		$this->assertEquals([-2.26, -2.25, -3.39], $this->getAmounts($this->cancel($ePass, 2)), 'la deuxième annulée');
		$this->assertEquals([-2.25, -2.26, -3.39], $this->getAmounts($this->cancel($ePass, 3)), 'la troisième annulée, qui ne solde pas');

		$html = $this->render($this->getCreditNote($ePass, 2)['invoice']);

		$this->assertTrue(DeliveryLib::undo($this->getPosition($ePass, 1)), 'la première remise à livrer');

		$this->assertEquals([-2.25, -2.25, -3.40], $this->getAmounts($this->cancel($ePass, 1)), 'puis annulée, elle solde');

		$this->assertEquals([-2.26, -2.25, -3.39], $this->getAmounts($this->getCreditNote($ePass, 2)), 'l\'avoir de la deuxième ne bouge pas');
		$this->assertEquals([-2.25, -2.26, -3.39], $this->getAmounts($this->getCreditNote($ePass, 3)), 'ni celui de la troisième');
		$this->assertEquals($this->stripIds($html), $this->stripIds($this->render($this->getCreditNote($ePass, 2)['invoice'])), 'ni son PDF, au caractère près');

	}

	// Résilié avant toute livraison, l'abonnement est soldé par un seul avoir, qui reprend les lignes de la finale
	public function testCanceledAtOnce(): void {

		$this->setToday();

		$ePass = $this->subscribeCount(25.0);

		$this->assertTrue(PassLib::cancel(new Pass(['id' => $ePass['id'], 'canceledReason' => 'Déménagement', 'cancelEnd' => 0])), 'résilié');

		$content = PassLib::getCreditNoteContent($this->getCreditNote($ePass, 1));

		$this->assertEquals([[-3.0, 2.2533, -6.76, 5.5], [-3.0, 2.2533, -6.76, 5.5], [-3.0, 3.3933, -10.18, 5.5]], $this->getLines($content), 'les lignes de la finale, au signe près');
		$this->assertEquals([1, 2, 3], $content['cDeliveryCanceled']->getColumn('position'), 'les trois livraisons');

	}

	/**
	 * Deux taux, chacun soldé à son compte. 32 € en trois livraisons : à 5,5 %, 4, 4 et 6 € de contenu, soit 23,56 € TTC et
	 * 6,37 / 6,37 / 9,59 € hors taxes ; à 20 %, 2 et 3 €, soit 8,44 € TTC et 2,79 / 4,24 € hors taxes. Les totaux du PDF,
	 * du CII et de l'UBL de chaque avoir sont les mêmes, au signe près : le XML d'un avoir porte des montants positifs.
	 *
	 * Le prix est choisi pour que la TVA de chaque avoir, son TTC moins la base de son cumul (`PassLib::getCreditNoteVat()`),
	 * soit aussi sa base multipliée par le taux : le CII ne se construit pas sans cela (BR-S-09,
	 * `\invoicing\CiiBuilderLib::getMissing()`), quand la règle admet un centime d'écart.
	 */
	public function testTwoRates(): void {

		$this->setToday();

		$ePass = $this->subscribeCount(32.0, [
			['Salade du mois', 2.0, 20.0],
			['Tisane du mois', 3.0, 20.0],
		]);

		foreach([
			1 => [[-2.12, -2.12, -3.20], [-0.93, -1.41]],
			2 => [[-2.12, -2.12, -3.19], [-0.93, -1.42]],
			3 => [[-2.13, -2.13, -3.20], [-0.93, -1.41]],
		] as $position => $expected) {

			$eSale = $this->cancel($ePass, $position);
			$content = PassLib::getCreditNoteContent($eSale);

			$this->assertEquals($expected, [$this->getAmountsAt($content, 5.5), $this->getAmountsAt($content, 20.0)], 'avoir '.$position);

			$html = $this->render($eSale['invoice']);
			$pdf = $this->readPdf($html);

			$this->assertEquals(2, count($pdf['byRate']), 'avoir '.$position.' : deux taux au bas de la pièce');

			[$cii, $ubl] = $this->readXml($eSale['invoice']);

			$this->assertEquals($this->getOpposite($cii), $pdf, 'avoir '.$position.' : le PDF et le CII');
			$this->assertEquals($this->getOpposite($ubl), $pdf, 'avoir '.$position.' : le PDF et l\'UBL');

		}

	}

	/**
	 * Le témoin du prix que `testTwoRates()` a quitté : 19 € en trois livraisons, au même contenu. À 5,5 %, 14,00 € TTC
	 * font 13,27 € hors taxes, à 20 %, 5,00 € TTC font 4,17 €. Le deuxième avoir prend la base de son cumul, 4,42 € à
	 * 5,5 % et 1,39 € à 20 %, dont la taxe, 0,25 € et 0,27 €, s'écarte d'un centime de la base multipliée par le taux,
	 * 0,2431 € et 0,278 € : la règle l'admet, et le contrôle du CII aussi, qui admet ce centime pour l'avoir d'un
	 * abonnement et pour lui seul (`\invoicing\CiiBuilderLib::isArithmeticConsistent()`). Son Factur-X part, comme celui
	 * des deux autres.
	 */
	public function testTwoRatesCentGap(): void {

		$this->setToday();

		$ePass = $this->subscribeCount(19.0, [
			['Salade du mois', 2.0, 20.0],
			['Tisane du mois', 3.0, 20.0],
		]);

		foreach([
			1 => [[-4.42, -0.24], [-1.39, -0.28], []],
			2 => [[-4.42, -0.25], [-1.39, -0.27], []],
			3 => [[-4.43, -0.24], [-1.39, -0.28], []],
		] as $position => [$expected55, $expected20, $missing]) {

			$eSale = $this->cancel($ePass, $position);
			$eInvoice = \selling\InvoiceLib::getById($eSale['invoice']['id']);

			$this->assertEquals(\selling\Customer::PRIVATE, $eInvoice['customer']['type'], 'avoir '.$position.' : un particulier');
			$this->assertEquals([$expected55, $expected20], [$this->getSplitAt($eSale, 5.5), $this->getSplitAt($eSale, 20.0)], 'avoir '.$position.' : la base et la taxe de chaque taux');

			[$eStructure, $eInvoiceXml] = $this->getElectronic($eInvoice);

			$this->assertEquals($missing, new \invoicing\CiiBuilderLib($eStructure, $eInvoiceXml)->getMissing(), 'avoir '.$position.' : ce qui manque au CII');

		}

	}

	/**
	 * Le témoin à 19 € pour un client professionnel, dont la vente est hors taxes : 14,00 € à 5,5 % et 5,00 € à 20 %, en
	 * trois livraisons de 4,66 / 4,67 / 4,67 € et 1,67 / 1,66 / 1,67 €. Chaque avoir prend la taxe de son cumul
	 * (`PassLib::getCreditNoteVat()`) : 25,63 c, 51,315 c puis la finale, 77 c, soit 0,26 / 0,25 / 0,26 € à 5,5 % ; 33,4 c,
	 * 66,6 c puis 100 c, soit 0,33 / 0,34 / 0,33 € à 20 %. Le deuxième avoir s'écarte d'un centime de la base multipliée par
	 * le taux à ses deux taux, 0,25685 € et 0,332 €. Sa facture prend la taxe de sa vente, et son CII se construit.
	 * Ensemble, les trois avoirs rendent la base et la taxe de la finale.
	 */
	public function testTwoRatesCentGapPro(): void {

		$this->setToday();

		$ePass = $this->subscribeCount(19.0, [
			['Salade du mois', 2.0, 20.0],
			['Tisane du mois', 3.0, 20.0],
		], pro: TRUE);

		$eSaleSubscription = \selling\SaleLib::getById($ePass['sale']['id']);

		$this->assertEquals(\selling\Sale::EXCLUDING, $eSaleSubscription['taxes'], 'témoin : la souscription est hors taxes');
		$this->assertEquals([[14.0, 0.77], [5.0, 1.0]], [$this->getSplitAt($eSaleSubscription, 5.5), $this->getSplitAt($eSaleSubscription, 20.0)], 'témoin : la finale');

		$sums = ['5.5' => [0.0, 0.0], '20' => [0.0, 0.0]];

		foreach([
			1 => [[-4.66, -0.26], [-1.67, -0.33]],
			2 => [[-4.67, -0.25], [-1.66, -0.34]],
			3 => [[-4.67, -0.26], [-1.67, -0.33]],
		] as $position => [$expected55, $expected20]) {

			$eSale = $this->cancel($ePass, $position);
			$eInvoice = \selling\InvoiceLib::getById($eSale['invoice']['id']);

			$this->assertEquals(\selling\Customer::PRO, $eInvoice['customer']['type'], 'avoir '.$position.' : un professionnel');
			$this->assertEquals([$expected55, $expected20], [$this->getSplitAt($eSale, 5.5), $this->getSplitAt($eSale, 20.0)], 'avoir '.$position.' : la base et la taxe de chaque taux');

			foreach([5.5, 20.0] as $vatRate) {

				$vatByRateSale = array_find($eSale['vatByRate'], fn(array $vatByRate) => (float)$vatByRate['vatRate'] === $vatRate);
				$vatByRateInvoice = array_find($eInvoice['vatByRate'], fn(array $vatByRate) => (float)$vatByRate['vatRate'] === $vatRate);

				$this->assertEquals([$vatByRateSale['amount'], $vatByRateSale['vat']], [$vatByRateInvoice['amount'], $vatByRateInvoice['vat']], 'avoir '.$position.', '.$vatRate.' % : la facture, celle de sa vente');

				$sums[(string)$vatRate][0] = round($sums[(string)$vatRate][0] + $vatByRateSale['amountExcludingVat'], 2);
				$sums[(string)$vatRate][1] = round($sums[(string)$vatRate][1] + $vatByRateSale['vat'], 2);

			}

			$this->assertEquals([$eSale['vat'], $eSale['priceIncludingVat']], [$eInvoice['vat'], $eInvoice['priceIncludingVat']], 'avoir '.$position.' : la taxe et le TTC de la facture, ceux de sa vente');

			[$eStructure, $eInvoiceXml] = $this->getElectronic($eInvoice);

			$this->assertEquals([], new \invoicing\CiiBuilderLib($eStructure, $eInvoiceXml)->getMissing(), 'avoir '.$position.' : le CII se construit');

			$pdf = $this->readPdf($this->render($eSale['invoice']));
			[$cii, $ubl] = $this->readXml($eSale['invoice']);

			$this->assertEquals($this->getOpposite($cii), $pdf, 'avoir '.$position.' : le PDF et le CII');
			$this->assertEquals($this->getOpposite($ubl), $pdf, 'avoir '.$position.' : le PDF et l\'UBL');

		}

		$this->assertEquals(['5.5' => [-14.0, -0.77], '20' => [-5.0, -1.0]], $sums, 'les trois avoirs rendent la base et la taxe de la finale');

	}

	/**
	 * Un taux que l'avoir ne rend pas n'a ni ligne ni taxe : un avoir ancien a déjà rendu tout ce que ce taux portait, et
	 * `PassLib::getRefundRates()` le ramène à zéro. L'autre taux garde ses lignes.
	 */
	public function testRateNotRefunded(): void {

		$this->setToday();

		$ePass = $this->subscribeCount(22.0, [['Salade du mois', 2.0, 20.0]]);

		$eSaleFirst = $this->cancel($ePass, 1);
		$eSaleSubscription = \selling\SaleLib::getById($ePass['sale']['id']);

		$total = array_find($eSaleSubscription['vatByRate'], fn(array $vatByRate) => (float)$vatByRate['vatRate'] === 20.0);

		// Sans build() : l'avoir d'un partage que le produit ne fait plus, qui a rendu tout le taux de 20 % d'un coup
		\selling\Item::model()
			->whereSale($eSaleFirst)
			->whereVatRate(20.0)
			->update(['price' => -1 * $total['amountIncludingVat']]);

		$eSaleFirst['vatByRate'] = array_map(fn(array $vatByRate) => ((float)$vatByRate['vatRate'] === 20.0) ? [
			'amount' => -1 * $total['amount'],
			'amountIncludingVat' => -1 * $total['amountIncludingVat'],
			'amountExcludingVat' => -1 * $total['amountExcludingVat'],
			'vat' => -1 * $total['vat'],
		] + $vatByRate : $vatByRate, $eSaleFirst['vatByRate']);

		\selling\Sale::model()
			->select(['vatByRate'])
			->update($eSaleFirst);

		$eSale = $this->cancel($ePass, 2);

		$this->assertEquals([5.5], array_map(fn($vatRate) => (float)$vatRate, array_column($eSale['vatByRate'], 'vatRate')), 'témoin : l\'avoir ne rend que le taux de 5,5 %');

		$content = PassLib::getCreditNoteContent($eSale);

		$this->assertEquals(['Poireau du mois', 'Carotte du mois', 'Chou du mois'], array_column($content['lines'], 'name'), 'les produits du taux rendu, seuls');
		$this->assertEquals($eSale['priceExcludingVat'], round(array_sum(array_column($content['lines'], 'amount')), 2), 'ils font le hors taxes de l\'avoir');
		$this->assertEquals([0, 1, 2], array_keys($content['lines']), 'une liste, dont la dernière ligne ferme le tableau');

		$pdf = $this->readPdf($this->render($eSale['invoice']));
		$this->assertEquals(['5.5'], array_map(strval(...), array_keys($pdf['byRate'])), 'ni ligne ni taxe à 20 % sur le PDF');

	}

	/**
	 * Un produit figé sans prix (`PassLib::buildProducts()`) garde sa ligne sur l'avoir, à zéro ou du même signe que les
	 * autres, jamais du signe contraire.
	 */
	public function testProductWithoutPrice(): void {

		$this->setToday();

		foreach([25.0, 5.17] as $price) {

			$ePass = $this->subscribeCount($price, [['Sachet du mois', NULL, 5.5]]);

			foreach([1, 2, 3] as $position) {

				$eSale = $this->cancel($ePass, $position);
				$content = PassLib::getCreditNoteContent($eSale);

				$this->assertEquals(4, count($content['lines']), $price.' €, avoir '.$position.' : une ligne par produit');
				$this->assertTrue(max(array_column($content['lines'], 'amount')) <= 0.0 and min(array_column($content['lines'], 'unitPrice')) >= 0.0, $price.' €, avoir '.$position.' : montants négatifs ou nuls, prix positifs ou nuls');
				$this->assertEquals($eSale['priceExcludingVat'], round(array_sum(array_column($content['lines'], 'amount')), 2), $price.' €, avoir '.$position.' : leur somme');

			}

		}

	}

	/**
	 * Une structure non assujettie : 30 € pour six livraisons, 7,57 € de courgettes et 22,43 € de salades sur la finale.
	 * Une livraison rend 5 €, dont 7,57 × 5 / 30 = 1,2616… soit 1,26 € de courgette et 3,74 € de salades, le centime
	 * restant allant à qui il manque le plus.
	 */
	public function testWithoutVat(): void {

		$hasVat = $this->eStructure->conf()['hasVat'];

		$this->setHasVat(FALSE);

		try {

			$this->setToday();

			$ePass = $this->subscribe($this->createOffer(), $this->getPaid(\Clock::date()));
			$eSale = $this->cancel($ePass, 2);
			$content = PassLib::getCreditNoteContent($eSale);

			$this->assertEquals([[-1.0, 1.2617, -1.26, 0.0], [-2.0, 1.8692, -3.74, 0.0]], $this->getLines($content), 'sans taux');
			$this->assertEquals(-5.0, $content['amount'], 'le prix de la livraison');
			$this->assertFalse(str_contains($this->render($eSale['invoice']), 'pdf-document-vat-rates'), 'aucune taxe sur le PDF');

		}
		finally {
			$this->eStructure->conf()['hasVat'] = $hasVat;
		}

	}

	/**
	 * Ce que le PDF dit des livraisons retirées, par leur date effective, dans son ordre : la deuxième, reculée après la
	 * quatrième, passe derrière elle, la cinquième, avancée avant la troisième, passe devant, et chacune garde sa date
	 * d'origine. La facture corrigée se cite une fois, avant le tableau.
	 */
	public function testDates(): void {

		$this->setToday();

		$ePass = $this->subscribe($this->createOffer(), $this->getPaid(\Clock::date()));

		$dates = $this->getDeliveries($ePass)->getColumn('date', 'position');
		$dateLater = date('Y-m-d', strtotime($dates[4].' + 2 days'));
		$dateEarlier = date('Y-m-d', strtotime($dates[3].' - 2 days'));

		foreach([2 => $dateLater, 5 => $dateEarlier] as $position => $date) {
			$eDelivery = $this->getPosition($ePass, $position);
			$eDelivery['date'] = $date;
			$this->assertTrue(DeliveryLib::move($eDelivery), 'livraison '.$position.' déplacée');
		}

		$getMoved = fn(string $date, string $dateInitial) => '<span style="white-space: nowrap">'.\util\DateUi::numeric($date).' (initialement le '.\util\DateUi::numeric($dateInitial).')</span>';

		$eSaleSingle = $this->cancel($ePass, 6);

		$this->assertEquals('1 livraison annulée, prévue le '.\util\DateUi::numeric($dates[6]), $this->getSentence($this->render($eSaleSingle['invoice'])), 'une livraison');

		$this->assertTrue(DeliveryLib::done($this->getPosition($ePass, 1)), 'la première faite');
		$this->assertTrue(PassLib::cancel(new Pass(['id' => $ePass['id'], 'canceledReason' => 'Déménagement', 'cancelEnd' => $this->getPosition($ePass, 1)['id']])), 'résilié');

		$eSale = $this->getCreditNote($ePass, 2);

		// La finale prend son numéro, que l'avoir cite
		$eInvoice = \selling\InvoiceLib::getById(\selling\SaleLib::getById($ePass['sale']['id'])['invoice']['id'], \selling\Invoice::getSelection());
		self::setGenerated($eInvoice);

		$html = $this->render($eSale['invoice']);

		$this->assertEquals(
			'4 livraisons annulées, prévues les '.$getMoved($dateEarlier, $dates[5]).', '.\util\DateUi::numeric($dates[3]).', '.\util\DateUi::numeric($dates[4]).' et '.$getMoved($dateLater, $dates[2]),
			$this->getSentence($html),
			'plusieurs livraisons, dont une avancée et une reculée'
		);

		$eInvoice = \selling\InvoiceLib::getById($eInvoice['id']);
		$reference = '<div class="pdf-document-callback"><div>Avoir de la facture '.encode($eInvoice['number']).' du '.\util\DateUi::numeric($eInvoice['date']).'</div>';

		$this->assertEquals([1, 1], [substr_count($html, 'Avoir de la facture'), substr_count($html, $reference)], 'la facture corrigée, une fois');
		$this->assertTrue(strpos($html, $reference) < strpos($html, '<table class="table-unstyled pdf-document-items">'), 'avant le tableau');

		// 4 livraisons d'une courgette et de deux salades
		$this->assertEquals([-4.0, -8.0], array_column(PassLib::getCreditNoteContent($eSale)['lines'], 'quantity'), 'les quantités de ses livraisons, sans celle de l\'autre avoir');

	}

	// Le nom de l'offre est un texte libre : le PDF l'imprime tel qu'il est écrit
	public function testOfferName(): void {

		$this->setToday();

		$name = 'Panier <b>du</b> décor & co';
		$ePass = $this->subscribe($this->createOffer(['name' => $name]), $this->getPaid(\Clock::date()));

		$this->assertTrue(str_contains($this->render($this->cancel($ePass, 2)['invoice']), '<b>'.encode($name).'</b><div>1 livraison annulée, '), 'le nom de l\'offre, échappé');

	}

	// Un carnet ne date une livraison que quand elle est faite : celles qu'il annule n'ont pas de date
	public function testCount(): void {

		$this->setToday();

		$ePass = $this->subscribeCount(25.0);

		$this->assertEquals('1 livraison annulée, sans date prévue', $this->getSentence($this->render($this->cancel($ePass, 2)['invoice'])), 'une livraison');

		$this->assertTrue(PassLib::cancel(new Pass(['id' => $ePass['id'], 'canceledReason' => 'Déménagement', 'cancelEnd' => 0])), 'résilié');

		$this->assertEquals('2 livraisons annulées, sans date prévue', $this->getSentence($this->render($this->getCreditNote($ePass, 1)['invoice'])), 'plusieurs');

	}

	/**
	 * Un avoir d'abonnement ne s'annule, ne se refait ni ne s'efface, par sa vente ni par sa facture : les avoirs qui le
	 * suivent partent de ce qu'il a retiré, et changeraient avec lui. Chaque refus tient au seul abonnement : le même
	 * avoir sans lui l'accepte.
	 */
	public function testFrozen(): void {

		$this->setToday();

		$ePass = $this->subscribeCount(25.0);
		$eSale = $this->cancel($ePass, 1);

		$this->assertEquals([TRUE, FALSE], [$eSale->isPassCreditNote(), $eSale->isPassSubscription()], 'l\'avoir d\'un abonnement');

		$getSale = fn(\selling\Sale $eSale) => [
			'annuler' => $eSale->acceptStatusCanceled(),
			'brouillon' => $eSale->acceptStatusDraft(),
			'effacer' => $eSale->acceptDelete(),
			'dupliquer' => $eSale->acceptDuplicate(),
		];

		// Détachée de sa facture, qui ferme déjà ces gestes, pour que le refus ne tienne qu'à l'abonnement
		$eSale['invoice'] = new \selling\Invoice();
		$eSaleWitness = (clone $eSale)->merge(['pass' => new Pass()]);

		$this->assertEquals(['annuler' => FALSE, 'brouillon' => FALSE, 'effacer' => FALSE, 'dupliquer' => FALSE], $getSale($eSale), 'sa vente');
		$this->assertEquals([TRUE, TRUE], [$eSaleWitness->acceptStatusCanceled(), $eSaleWitness->acceptDuplicate()], 'témoin : sans l\'abonnement');

		$eInvoice = \selling\InvoiceLib::getById($this->getCreditNote($ePass, 1)['invoice']['id'], \selling\Invoice::getSelection());
		self::setGenerated($eInvoice);
		$eInvoice = \selling\InvoiceLib::getById($eInvoice['id'], \selling\Invoice::getSelection());

		$getInvoice = fn(\selling\Invoice $eInvoice) => [
			'annuler' => $eInvoice->acceptStatusCanceled(),
			'refaire' => $eInvoice->acceptRegenerate(),
			'corriger' => $eInvoice->acceptCreditNote(),
			'effacer' => (clone $eInvoice)->merge(['status' => \selling\Invoice::DRAFT])->acceptDelete(),
		];

		$eInvoiceWitness = (clone $eInvoice)->merge(['passSubscription' => FALSE]);

		$this->assertEquals(['annuler' => FALSE, 'refaire' => FALSE, 'corriger' => FALSE, 'effacer' => FALSE], $getInvoice($eInvoice), 'sa facture');
		$this->assertEquals(['annuler' => TRUE, 'refaire' => TRUE, 'corriger' => TRUE, 'effacer' => TRUE], $getInvoice($eInvoiceWitness), 'témoin : sans l\'abonnement');

	}

	// L'avoir d'une vente hors abonnement garde ses articles
	public function testOrdinaryCreditNote(): void {

		$this->setToday();

		$eSale = $this->createSale();
		$this->createItem($eSale, unitPrice: 12.0);

		$eSaleCredit = $this->createSale();
		$this->createItem($eSaleCredit, unitPrice: -12.0);

		// Sans le panneau de l'avoir, que ce cas n'éprouve pas : seul compte le lien qu'il pose
		\selling\Sale::model()->update($eSaleCredit, ['duplicateOf' => $eSale]);

		$eSaleCredit = \selling\SaleLib::getById($eSaleCredit['id']);

		$this->assertFalse($eSaleCredit->isPassCreditNote(), 'pas l\'avoir d\'un abonnement');

		$eInvoice = \selling\InvoiceLib::getNew($this->eStructure, \selling\Invoice::FINAL)->merge([
			'customer' => $eSaleCredit['customer'],
			'status' => \selling\Invoice::CONFIRMED,
			'cSale' => new \Collection([$eSaleCredit]),
			'sales' => [$eSaleCredit['id']],
			'date' => \Clock::date(),
		]);

		\selling\InvoiceLib::create($eInvoice);

		$this->assertTrue(\selling\InvoiceLib::getById($eInvoice['id'])->isCreditNote(), 'témoin : un avoir');
		$this->assertFalse($this->fill($eInvoice)->offsetExists('passContent'), 'aucun contenu d\'abonnement');

	}

	/**
	 * Un carnet de trois livraisons réglé à la souscription : un produit à 4 €, un autre à 4 € et un troisième à 6 €, à 5,5 %,
	 * puis ceux de `$more` (nom, prix ou NULL, taux). Les produits se créent dans l'ordre du contenu, que l'abonnement
	 * garde (`PassLib::getProducts()`, par identifiant).
	 */
	private function subscribeCount(float $price, array $more = [], bool $pro = FALSE): Pass {

		$numbers = [];
		$free = [];

		foreach([
			['Poireau du mois', 4.0, 5.5],
			['Carotte du mois', 4.0, 5.5],
			['Chou du mois', 6.0, 5.5],
			...$more
		] as [$name, $privatePrice, $vatRate]) {

			$eProduct = $this->createProduct($name, ['privatePrice' => $privatePrice ?? 1.0, 'vat' => $this->getVat($vatRate)]);
			$numbers[$eProduct['id']] = 1;

			if($privatePrice === NULL) {
				$free[] = $eProduct['id'];
			}

		}

		$eOffer = $this->createOffer(['type' => Offer::COUNT, 'deliveries' => 3, 'price' => $price], $numbers);

		// Le prix retiré du catalogue après la création de l'offre, en mémoire : seule la souscription le lit
		foreach($eOffer['cOfferProduct'] as $eOfferProduct) {
			if(in_array($eOfferProduct['product']['id'], $free, TRUE)) {
				$eOfferProduct['product']['privatePrice'] = NULL;
			}
		}

		$input = ['startAt' => NULL] + $this->getPaid(\Clock::date());

		return $pro ? $this->subscribePro($eOffer, $input) : $this->subscribe($eOffer, $input);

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

	private function getLines(array $content): array {
		return array_map(fn(array $line) => $this->getLineValues($line), $content['lines']);
	}

	private function getAmounts(\selling\Sale $eSale): array {
		return array_column(PassLib::getCreditNoteContent($eSale)['lines'], 'amount');
	}

	private function getSplitAt(\selling\Sale $eSale, float $vatRate): array {
		$vatByRate = array_find($eSale['vatByRate'], fn(array $vatByRate) => (float)$vatByRate['vatRate'] === $vatRate);
		return [$vatByRate['amountExcludingVat'], $vatByRate['vat']];
	}

	private function getAmountsAt(array $content, float $vatRate): array {
		return array_column(array_filter($content['lines'], fn(array $line) => $line['vatRate'] === $vatRate), 'amount');
	}

	// Les totaux d'une pièce au signe contraire
	private function getOpposite(array $values): array {
		return array_map(fn(array|float $value) => is_array($value) ? $this->getOpposite($value) : -1 * $value, $values);
	}

	// La ligne des livraisons annulées, sous le nom de l'offre
	private function getSentence(string $html): ?string {

		preg_match('#<b>Panier du décor</b><div>(.*?)</div>#', $html, $matches);

		return $matches[1] ?? NULL;

	}

	// L'identifiant d'un texte riche change à chaque rendu
	private function stripIds(string $html): string {
		return preg_replace('#reador-[0-9a-f]+#', 'reador', $html);
	}

}
?>
