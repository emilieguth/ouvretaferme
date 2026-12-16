<?php
namespace pass;

/**
 * Les lignes du XML de l'avoir des livraisons d'un abonnement (`PassLib::getCreditNoteLines()`) : une par produit et par
 * livraison annulée, celles de la finale qu'il corrige au signe près, chacune désignant sa livraison par une note
 * (BT-127), sans date. Ce qui est éprouvé :
 * - le partage du montant d'un produit entre ses livraisons (`PassLib::getCreditNoteDeliveryAmounts()`), sur des valeurs
 *   posées à la main ;
 * - l'identifiant de chaque ligne, celui de la ligne de la finale qu'elle retire, dont le rang ne suit pas les lignes de
 *   l'avoir ;
 * - la note, par la date prévue, la date d'origine d'une livraison déplacée, ou l'absence de date d'un carnet ;
 * - le CII et l'UBL de l'avoir : valeurs positives, ni période ni date de livraison, la finale citée, et chaque produit
 *   égal à sa ligne du PDF.
 *
 * Le contrat qui sert de fil est celui de `InvoiceLinesTest` : 60 € TTC, six livraisons d'un produit à 4,00 €, d'un autre
 * à 3,40 € et d'un troisième à 3,00 €, tous à 5,5 %. La finale porte 21,86 €, 18,58 € et 16,43 € hors taxes, soit par
 * livraison 3,64 3,65 3,64 3,64 3,65 3,64, puis 3,10 3,09 3,10 3,10 3,09 3,10, puis 2,74 2,74 2,74 2,73 2,74 2,74
 * (`PassLib::getDeliveryAmounts()`).
 *
 * Le jour du test est le dernier jour facturé de la structure, ou aujourd'hui, et jamais un mardi, jour des livraisons
 * de l'offre du décor.
 *
 * Lancement : dev/test package=pass file=CreditNoteLines
 */
class CreditNoteLinesTest extends InvoiceContentFixtureTest {

	/**
	 * Au prorata des lignes de la finale, au centime inférieur, puis les centimes restants aux plus forts restes. Les poids
	 * de la finale du contrat pour le premier produit, positions 1 à 5 : 3,64 3,65 3,64 3,64 3,65, soit 18,22 €.
	 */
	public function testDeliveryAmounts(): void {

		$weights = [1 => 3.64, 2 => 3.65, 3 => 3.64, 4 => 3.64, 5 => 3.65];

		foreach([
			// 18,22 × 3,64 / 18,22 : chaque livraison reprend sa ligne de la finale
			'au montant des poids' => [18.22, $weights, [1 => 3.64, 2 => 3.65, 3 => 3.64, 4 => 3.64, 5 => 3.65]],
			// 1 818 × 364 / 1 822 = 363,19…, reste 366 ; 1 818 × 365 / 1 822 = 364,20…, reste 362 : 1 817 c, le centime
			// restant au plus fort reste, la première des trois positions à 366
			'9 c de moins' => [18.18, $weights, [1 => 3.64, 2 => 3.64, 3 => 3.63, 4 => 3.63, 5 => 3.64]],
			// 1 831 × 364 / 1 822 = 365,79…, reste 1 454 ; 1 831 × 365 / 1 822 = 366,80…, reste 1 463 : 1 827 c, quatre
			// centimes, aux positions 2 et 5 puis 1 et 3
			'9 c de plus' => [18.31, $weights, [1 => 3.66, 2 => 3.67, 3 => 3.66, 4 => 3.65, 5 => 3.67]],
			// Deux restes égaux : la première position
			'égalité de restes' => [0.03, [5 => 1.0, 2 => 1.0], [2 => 0.02, 5 => 0.01]],
			// Un produit sans prix sur la finale : la dernière prend tout
			'poids nuls' => [0.05, [1 => 0.0, 4 => 0.0], [1 => 0.0, 4 => 0.05]],
			'une livraison' => [3.10, [6 => 3.10], [6 => 3.10]],
			'rien à rendre' => [0.0, [2 => 3.09, 3 => 3.10], [2 => 0.0, 3 => 0.0]],
		] as $case => [$amount, $weightsCase, $expected]) {

			$amounts = PassLib::getCreditNoteDeliveryAmounts($amount, $weightsCase);

			$this->assertEquals($expected, $amounts, $case);
			$this->assertEquals($amount, round(array_sum($amounts), 2), $case.' : la somme');

		}

	}

	/**
	 * Résilié après deux livraisons, l'avoir retire les positions 3 à 6 : 40 € TTC, 37,91 € hors taxes, dont 14,57 €,
	 * 12,39 € et 10,95 € aux produits (l'avoir 187257 de la dev). Chaque produit garde ses lignes de la finale, dont
	 * la somme fait déjà son montant : 3,64 3,64 3,65 3,64 ; 3,10 3,10 3,09 3,10 ; 2,74 2,73 2,74 2,74.
	 */
	public function testCancelAfterTwo(): void {

		$this->setToday();

		$ePass = $this->subscribeContent();

		$this->assertTrue(PassLib::cancel(new Pass(['id' => $ePass['id'], 'canceledReason' => 'Déménagement', 'cancelEnd' => $this->getPosition($ePass, 2)['id']])), 'résilié après deux livraisons');

		$eSale = $this->getCreditNote($ePass, 3);
		$item = $this->getItem($eSale);

		$this->assertEquals([-14.57, -12.39, -10.95], array_column(PassLib::getCreditNoteContent($eSale)['lines'], 'amount'), 'témoin : les produits du PDF');

		$this->assertEquals([
			$item.'-1-3' => -3.64, $item.'-1-4' => -3.64, $item.'-1-5' => -3.65, $item.'-1-6' => -3.64,
			$item.'-2-3' => -3.10, $item.'-2-4' => -3.10, $item.'-2-5' => -3.09, $item.'-2-6' => -3.10,
			$item.'-3-3' => -2.74, $item.'-3-4' => -2.73, $item.'-3-5' => -2.74, $item.'-3-6' => -2.74,
		], $this->getAmounts($eSale), 'une ligne par produit et par livraison, celle de la finale');

		$lines = $this->getLines($eSale);
		$dates = $this->getDates($ePass);

		$this->assertEquals([-1.0], array_values(array_unique(array_column($lines, 'quantity'))), 'la quantité de la finale par livraison');
		$this->assertEquals([3.6433, 3.0967, 2.7383], array_values(array_unique(array_column($lines, 'unitPrice'))), 'le prix du PDF, le même sur les lignes d\'un produit');
		$this->assertEquals([NULL], array_values(array_unique(array_column($lines, 'date'))), 'aucune date');
		$this->assertEquals('Livraison annulée, prévue le '.\util\DateUi::numeric($dates[3]), $lines[0]['note'], 'la note de la position 3');
		$this->assertEquals('Livraison annulée, prévue le '.\util\DateUi::numeric($dates[6]), $lines[11]['note'], 'celle de la position 6');

	}

	/**
	 * La sixième livraison annulée, puis l'abonnement résilié : le second avoir solde le contrat, et ferme chaque produit
	 * sur la finale (`PassLib::getCreditNoteVat()`). Ses produits font 18,22 €, 15,48 € et 13,69 €, la somme des cinq lignes
	 * de la finale qu'ils retirent, qu'ils reprennent chacune. L'avoir 70020 de la dev, émis avant cette fermeture, porte
	 * 18,18 € au premier produit, que `testDeliveryAmounts()` partage.
	 */
	public function testClosingCreditNote(): void {

		$this->setToday();

		$ePass = $this->subscribeContent();

		$this->assertTrue(DeliveryLib::cancel($this->getPosition($ePass, 6)), 'la sixième annulée');
		$this->assertTrue(PassLib::cancel(new Pass(['id' => $ePass['id'], 'canceledReason' => 'Déménagement', 'cancelEnd' => 0])), 'résilié');

		$eSale = $this->getCreditNote($ePass, 1);
		$item = $this->getItem($eSale);

		$this->assertEquals([-18.22, -15.48, -13.69], array_column(PassLib::getCreditNoteContent($eSale)['lines'], 'amount'), 'témoin : les produits du PDF');

		$this->assertEquals([
			$item.'-1-1' => -3.64, $item.'-1-2' => -3.65, $item.'-1-3' => -3.64, $item.'-1-4' => -3.64, $item.'-1-5' => -3.65,
			$item.'-2-1' => -3.10, $item.'-2-2' => -3.09, $item.'-2-3' => -3.10, $item.'-2-4' => -3.10, $item.'-2-5' => -3.09,
			$item.'-3-1' => -2.74, $item.'-3-2' => -2.74, $item.'-3-3' => -2.74, $item.'-3-4' => -2.73, $item.'-3-5' => -2.74,
		], $this->getAmounts($eSale), 'les lignes de la finale');

		$eSaleFirst = $this->getCreditNote($ePass, 6);
		$itemFirst = $this->getItem($eSaleFirst);

		$this->assertEquals([$itemFirst.'-1-6', $itemFirst.'-2-6', $itemFirst.'-3-6'], array_keys($this->getAmounts($eSaleFirst)), 'le premier avoir, une ligne par produit');

	}

	/**
	 * Le premier produit à 20 %, puis les trois du contrat à 5,5 %. Le premier avoir a rendu tout le taux de 20 %, le
	 * second ne rend que 5,5 % : ses produits gardent leur rang sur la finale, 2, 3 et 4, quand ses lignes au PDF se
	 * renumérotent.
	 */
	public function testRateNotRefundedKeepsRank(): void {

		$this->setToday();

		$ePass = $this->subscribeContent([['Salade du mois', 2.0, 20.0]]);

		$eSaleFirst = $this->getCreditNoteOf($ePass, 1);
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

		$eSale = $this->getCreditNoteOf($ePass, 2);

		$this->assertEquals([5.5], array_map(fn($vatRate) => (float)$vatRate, array_column($eSale['vatByRate'], 'vatRate')), 'témoin : l\'avoir ne rend que le taux de 5,5 %');
		$this->assertEquals([0, 1, 2], array_keys(PassLib::getCreditNoteContent($eSale)['lines']), 'témoin : trois lignes au PDF');

		$item = $this->getItem($eSale);

		$this->assertEquals([$item.'-2-2', $item.'-3-2', $item.'-4-2'], array_keys($this->getAmounts($eSale)), 'le rang de la finale');
		$this->assertEquals(['Poireau du mois', 'Carotte du mois', 'Chou du mois'], array_column($this->getLines($eSale), 'name'), 'les produits du taux rendu');

	}

	/** Une livraison avancée et une reculée portent leur date d'origine, comme au PDF. */
	public function testMovedDates(): void {

		$this->setToday();

		$ePass = $this->subscribeContent();

		$dates = $this->getDates($ePass);
		$dateLater = date('Y-m-d', strtotime($dates[4].' + 2 days'));
		$dateEarlier = date('Y-m-d', strtotime($dates[3].' - 2 days'));

		foreach([2 => $dateLater, 5 => $dateEarlier] as $position => $date) {
			$eDelivery = $this->getPosition($ePass, $position);
			$eDelivery['date'] = $date;
			$this->assertTrue(DeliveryLib::move($eDelivery), 'livraison '.$position.' déplacée');
		}

		$this->assertTrue(PassLib::cancel(new Pass(['id' => $ePass['id'], 'canceledReason' => 'Déménagement', 'cancelEnd' => $this->getPosition($ePass, 1)['id']])), 'résilié après la première');

		$notes = array_column($this->getLines($this->getCreditNote($ePass, 2)), 'note', 'id');
		$item = $this->getItem($this->getCreditNote($ePass, 2));

		$this->assertEquals([
			'Livraison annulée, prévue le '.\util\DateUi::numeric($dateLater).' (initialement le '.\util\DateUi::numeric($dates[2]).')',
			'Livraison annulée, prévue le '.\util\DateUi::numeric($dates[3]),
			'Livraison annulée, prévue le '.\util\DateUi::numeric($dates[4]),
			'Livraison annulée, prévue le '.\util\DateUi::numeric($dateEarlier).' (initialement le '.\util\DateUi::numeric($dates[5]).')',
			'Livraison annulée, prévue le '.\util\DateUi::numeric($dates[6]),
		], [$notes[$item.'-1-2'], $notes[$item.'-1-3'], $notes[$item.'-1-4'], $notes[$item.'-1-5'], $notes[$item.'-1-6']], 'par position, chacune à sa date');

	}

	/** Un carnet ne date une livraison que quand elle est faite : celle qu'il annule n'a pas de date prévue. */
	public function testCount(): void {

		$this->setToday();

		$ePass = $this->subscribeContent(offer: ['type' => Offer::COUNT, 'deliveries' => 3], input: ['startAt' => NULL]);

		$lines = $this->getLines($this->getCreditNoteOf($ePass, 2));

		$this->assertEquals(3, count($lines), 'une ligne par produit');
		$this->assertEquals(['Livraison annulée, sans date prévue'], array_values(array_unique(array_column($lines, 'note'))), 'sans date prévue');
		$this->assertEquals([2], array_values(array_unique(array_map(fn(array $line) => (int)substr($line['id'], strrpos($line['id'], '-') + 1), $lines))), 'la position de la livraison');

	}

	/**
	 * Un produit figé sans prix (`PassLib::buildProducts()`) ne porte à la finale que les centimes du partage du prix, ici
	 * 0,04 €, 0,01 € à quatre livraisons sur six : il garde ses lignes, de ces poids, sans jamais changer de signe.
	 */
	public function testProductWithoutPrice(): void {

		$this->setToday();

		$ePass = $this->subscribeContent([['Sachet du mois', NULL, 5.5]]);

		$this->assertTrue(PassLib::cancel(new Pass(['id' => $ePass['id'], 'canceledReason' => 'Déménagement', 'cancelEnd' => $this->getPosition($ePass, 3)['id']])), 'résilié après trois livraisons');

		$eSale = $this->getCreditNote($ePass, 4);
		$lines = $this->getLines($eSale);

		$this->assertEquals(12, count($lines), 'quatre produits, trois livraisons');
		$sachet = array_column(array_filter($lines, fn(array $line) => $line['name'] === 'Sachet du mois'), 'amount', 'id');
		$sachetContent = array_find(PassLib::getCreditNoteContent($eSale)['lines'], fn(array $line) => $line['name'] === 'Sachet du mois');

		$this->assertEquals(0.04, $sachetContent['amountFinal'], 'témoin : le sachet à la finale');
		$this->assertEquals([-0.01, 0.0, -0.01], array_values($sachet), 'le sachet, au prorata de la finale');
		$this->assertEquals($sachetContent['amount'], round(array_sum($sachet), 2), 'le sachet du PDF');
		$this->assertTrue(max(array_column($lines, 'amount')) <= 0.0, 'aucun montant positif');
		$this->assertEquals($eSale['priceExcludingVat'], round(array_sum(array_column($lines, 'amount')), 2), 'la base de l\'avoir');

	}

	/**
	 * Sur deux résiliations, chaque ligne d'avoir reste à moins de 0,02 € de quantité × prix, et aucune ne change de
	 * signe : chaque livraison reprend sa part de la finale, qui suit le cumul arrondi du produit
	 * (`PassLib::getDeliveryAmounts()`), puis le partage arrondit cette part au centime. Ces deux arrondis se cumulent sur
	 * une ligne, et aucune borne sous 0,02 € ne s'en démontre : l'écart mesuré monte à 0,015 € sur les 55 avoirs
	 * d'abonnement de la dev et à 0,0196 € sur 1 050 contrats tirés, sans aucune ligne à 0,02 €. Deux cas :
	 * - le contrat de 399,75 € en quarante livraisons, résilié après deux : 3,6432 € par livraison au premier produit, 38
	 *   lignes, jusqu'à 0,0168 € d'écart. Sur une finale de quarante livraisons d'une unité, le prix vaut le montant du
	 *   produit en centimes divisé par 40, un multiple de 0,00025 € : 3,6433 € ne s'y atteint pas, 145,73 / 40 donnant
	 *   3,6432 € ;
	 * - le contrat de 60 € avec un sachet sans prix, résilié avant toute livraison : 0,04 € pour six livraisons, 0,0067 €
	 *   chacune.
	 */
	public function testUnitPriceGap(): void {

		$this->setToday();

		$ePassLong = $this->subscribeContent(offer: ['type' => Offer::COUNT, 'deliveries' => 40, 'price' => 399.75], input: ['startAt' => NULL]);
		$this->assertTrue(PassLib::cancel(new Pass(['id' => $ePassLong['id'], 'canceledReason' => 'Déménagement', 'cancelEnd' => $this->getPosition($ePassLong, 2)['id']])), 'quarante livraisons, résilié après deux');

		$ePassFree = $this->subscribeContent([['Sachet du mois', NULL, 5.5]]);
		$this->assertTrue(PassLib::cancel(new Pass(['id' => $ePassFree['id'], 'canceledReason' => 'Déménagement', 'cancelEnd' => 0])), 'le sachet, résilié avant toute livraison');

		foreach([
			'quarante livraisons' => [$this->getCreditNote($ePassLong, 3), 'Poireau du mois', 38, 3.6432],
			'le sachet' => [$this->getCreditNote($ePassFree, 1), 'Sachet du mois', 6, 0.0067],
		] as $case => [$eSale, $name, $count, $unitPrice]) {

			$lines = $this->getLines($eSale);
			$product = array_values(array_filter($lines, fn(array $line) => $line['name'] === $name));

			$this->assertEquals([$count, [$unitPrice]], [count($product), array_values(array_unique(array_column($product, 'unitPrice')))], $case.' : témoin, ses lignes et son prix');

			$gaps = array_map(fn(array $line) => round(abs($line['quantity'] * $line['unitPrice'] - $line['amount']), 6), $lines);

			$this->assertTrue(max($gaps) < 0.02, $case.' : chaque ligne à moins de 0,02 € de quantité × prix ('.max($gaps).')');
			$this->assertTrue(max(array_column($lines, 'amount')) <= 0.0, $case.' : aucun montant positif');
			$this->assertEquals($eSale['priceExcludingVat'], round(array_sum(array_column($lines, 'amount')), 2), $case.' : la base de l\'avoir');

		}

	}

	/**
	 * Le CII et l'UBL de l'avoir de `testCancelAfterTwo()` : douze lignes aux valeurs positives, chacune avec sa note et
	 * sans période, ni période de facture ni date de livraison, la finale citée (BT-25). Chaque produit y fait sa ligne
	 * du PDF, au même prix et au même taux.
	 */
	public function testXml(): void {

		$this->setToday();

		$ePass = $this->subscribeContent();

		$this->assertTrue(PassLib::cancel(new Pass(['id' => $ePass['id'], 'canceledReason' => 'Déménagement', 'cancelEnd' => $this->getPosition($ePass, 2)['id']])), 'résilié après deux livraisons');

		// La finale prend son numéro, que l'avoir cite
		$eInvoiceFinal = \selling\InvoiceLib::getById(\selling\SaleLib::getById($ePass['sale']['id'])['invoice']['id'], \selling\Invoice::getSelection());
		self::setGenerated($eInvoiceFinal);
		$eInvoiceFinal = \selling\InvoiceLib::getById($eInvoiceFinal['id']);

		$eSale = $this->getCreditNote($ePass, 3);
		$item = $this->getItem($eSale);

		[$eStructure, $eInvoice] = $this->getElectronic($eSale['invoice']);

		$this->assertTrue($eInvoice->isPassCreditNote(), 'l\'avoir d\'un abonnement');

		$cii = $this->buildCii($eStructure, $eInvoice);
		$xpath = $this->getCiiXpath($cii);

		$this->assertEquals('381', $xpath->query('//*[local-name()="TypeCode" and parent::*[local-name()="ExchangedDocument"]]')->item(0)->textContent, 'un avoir');
		$this->assertEquals($eInvoiceFinal['number'], $xpath->query('//ram:InvoiceReferencedDocument/ram:IssuerAssignedID')->item(0)?->textContent, 'BT-25 : la finale');
		$this->assertEquals([0, 0, 0], [
			$xpath->query('//ram:IncludedSupplyChainTradeLineItem//ram:BillingSpecifiedPeriod')->length,
			$xpath->query('//ram:ApplicableHeaderTradeSettlement/ram:BillingSpecifiedPeriod')->length,
			$xpath->query('//ram:ActualDeliverySupplyChainEvent')->length,
		], 'ni BG-26, ni BG-14, ni BT-72');

		$notes = [];

		foreach($xpath->query('//ram:IncludedSupplyChainTradeLineItem') as $node) {
			$notes[$xpath->query('ram:AssociatedDocumentLineDocument/ram:LineID', $node)->item(0)->textContent] = $xpath->query('ram:AssociatedDocumentLineDocument/ram:IncludedNote/ram:Content', $node)->item(0)?->textContent;
		}

		$this->assertEquals(12, count(array_filter($notes)), 'BT-127 sur chaque ligne');
		$this->assertEquals(0, $xpath->query('//ram:AssociatedDocumentLineDocument/ram:IncludedNote/ram:SubjectCode')->length, 'sans code de sujet');
		$this->assertEquals('Livraison annulée, prévue le '.\util\DateUi::numeric($this->getDates($ePass)[5]), $notes[$item.'-2-5'], 'la note de la Carotte, position 5');

		$expected = [];

		foreach($this->getLines($eSale) as $line) {
			$expected[$line['id']] = [
				'id' => $line['id'],
				'name' => $line['name'],
				'quantity' => -1 * $line['quantity'],
				'unitPrice' => $line['unitPrice'],
				'amount' => -1 * $line['amount'],
				'vatRate' => 5.5,
				'period' => NULL,
			];
		}

		$this->assertEquals(['lines' => $expected, 'period' => NULL], $this->readCiiLines($cii), 'les lignes du CII, en positif');
		$this->assertEquals(3.64, $expected[$item.'-1-3']['amount'], 'témoin : la valeur de la ligne');

		$ubl = $this->buildUbl($eStructure, $eInvoice);

		$this->assertEquals(['lines' => $expected, 'period' => NULL], $this->readUblCreditNoteLines($ubl), 'les lignes de l\'UBL, les mêmes');

		$ublXpath = $this->getUblXpath($ubl);
		$this->assertEquals($notes, array_combine(
			array_map(fn(\DOMNode $node) => $node->textContent, iterator_to_array($ublXpath->query('//cac:CreditNoteLine/cbc:ID'))),
			array_map(fn(\DOMNode $node) => $node->textContent, iterator_to_array($ublXpath->query('//cac:CreditNoteLine/cbc:Note')))
		), 'les notes de l\'UBL, celles du CII');

		// Chaque produit du PDF : la somme de ses lignes, son prix et son taux
		foreach($this->fill($eSale['invoice'])['passContent']['lines'] as $line) {

			$xml = array_filter($expected, fn(array $value) => $value['name'] === $line['name']);

			$this->assertEquals(-1 * $line['amount'], round(array_sum(array_column($xml, 'amount')), 2), $line['name'].' : la somme de ses lignes, le montant du PDF');
			$this->assertEquals([$line['unitPrice']], array_values(array_unique(array_column($xml, 'unitPrice'))), $line['name'].' : le prix du PDF');
			$this->assertEquals([$line['vatRate']], array_values(array_unique(array_column($xml, 'vatRate'))), $line['name'].' : le taux du PDF');

		}

	}

	/** L'avoir d'une vente hors abonnement et la finale gardent leur forme : aucune note, l'article seul pour l'avoir. */
	public function testOtherDocuments(): void {

		$this->setToday();

		$ePass = $this->subscribeContent();

		[, $eInvoiceFinal] = $this->getElectronic(\selling\InvoiceLib::getById(\selling\SaleLib::getById($ePass['sale']['id'])['invoice']['id']));

		$this->assertFalse($eInvoiceFinal->isPassCreditNote(), 'la finale n\'est pas un avoir d\'abonnement');
		$this->assertEquals([NULL], array_values(array_unique(array_column($eInvoiceFinal['passLines'], 'note'))), 'la finale, sans note');

		$eSale = $this->createSale();
		$this->createItem($eSale, unitPrice: -12.0);

		$eInvoice = \selling\InvoiceLib::getNew($this->eStructure, \selling\Invoice::FINAL)->merge([
			'customer' => $eSale['customer'],
			'status' => \selling\Invoice::CONFIRMED,
			'cSale' => new \Collection([\selling\SaleLib::getById($eSale['id'])]),
			'sales' => [$eSale['id']],
			'date' => \Clock::date(),
		]);

		\selling\InvoiceLib::create($eInvoice);

		[$eStructure, $eInvoice] = $this->getElectronic($eInvoice);

		$this->assertTrue($eInvoice->isCreditNote() and $eInvoice->isPassCreditNote() === FALSE, 'un avoir ordinaire');
		$this->assertFalse($eInvoice->offsetExists('passLines'), 'sans ligne par livraison');
		$this->assertEquals(0, $this->getCiiXpath($this->buildCii($eStructure, $eInvoice))->query('//ram:AssociatedDocumentLineDocument/ram:IncludedNote')->length, 'sans note');

	}

	/** Les lignes d'un avoir à l'UBL (`cac:CreditNoteLine`), sous la forme de `readUblLines()`. */
	private function readUblCreditNoteLines(string $xml): array {

		$xpath = $this->getUblXpath($xml);

		$lines = [];

		foreach($xpath->query('//cac:CreditNoteLine') as $node) {

			$id = $xpath->query('cbc:ID', $node)->item(0)->textContent;

			$lines[$id] = [
				'id' => $id,
				'name' => $xpath->query('cac:Item/cbc:Name', $node)->item(0)->textContent,
				'quantity' => (float)$xpath->query('cbc:CreditedQuantity', $node)->item(0)->textContent,
				'unitPrice' => (float)$xpath->query('cac:Price/cbc:PriceAmount', $node)->item(0)->textContent,
				'amount' => (float)$xpath->query('cbc:LineExtensionAmount', $node)->item(0)->textContent,
				'vatRate' => (float)$xpath->query('cac:Item/cac:ClassifiedTaxCategory/cbc:Percent', $node)->item(0)->textContent,
				'period' => ($xpath->query('cac:InvoicePeriod', $node)->length === 0) ? NULL : [],
			];

		}

		return [
			'lines' => $lines,
			'period' => ($xpath->query('/*/cac:InvoicePeriod/cbc:StartDate')->length === 0) ? NULL : [],
		];

	}

	/**
	 * Le contrat de 60 € réglé à la souscription, ses trois produits puis ceux de `$more` (nom, prix ou NULL, taux) : un
	 * produit de `$more` à 20 % passe devant, pour qu'un taux sauté se voie au rang des suivants.
	 */
	private function subscribeContent(array $more = [], array $offer = [], array $input = []): Pass {

		$products = [
			['Poireau du mois', 4.0, 5.5],
			['Carotte du mois', 3.4, 5.5],
			['Chou du mois', 3.0, 5.5],
		];

		foreach($more as $product) {
			if($product[2] === 20.0) {
				array_unshift($products, $product);
			} else {
				$products[] = $product;
			}
		}

		$numbers = [];
		$free = [];

		foreach($products as [$name, $privatePrice, $vatRate]) {

			$eProduct = $this->createProduct($name, ['privatePrice' => $privatePrice ?? 1.0, 'vat' => $this->getVat($vatRate)]);
			$numbers[$eProduct['id']] = 1;

			if($privatePrice === NULL) {
				$free[] = $eProduct['id'];
			}

		}

		$eOffer = $this->createOffer($offer + ['price' => 60.0], $numbers);

		// Le prix retiré du catalogue après la création de l'offre, en mémoire : seule la souscription le lit
		foreach($eOffer['cOfferProduct'] as $eOfferProduct) {
			if(in_array($eOfferProduct['product']['id'], $free, TRUE)) {
				$eOfferProduct['product']['privatePrice'] = NULL;
			}
		}

		return $this->subscribe($eOffer, $input + $this->getPaid(\Clock::date()));

	}

	private function getPosition(Pass $ePass, int $position): Delivery {
		return $this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] === $position)->first();
	}

	// L'avoir qui a annulé la livraison de cette position
	private function getCreditNote(Pass $ePass, int $position): \selling\Sale {
		return \selling\SaleLib::getById($this->getPosition($ePass, $position)['creditNote']['id']);
	}

	// La livraison annulée seule, et l'avoir qui la rend
	private function getCreditNoteOf(Pass $ePass, int $position): \selling\Sale {

		$this->assertTrue(DeliveryLib::cancel($this->getPosition($ePass, $position)), 'livraison '.$position.' annulée');

		return $this->getCreditNote($ePass, $position);

	}

	// L'article de l'avoir au taux des produits du contrat
	private function getItem(\selling\Sale $eSale): int {
		return \selling\ItemLib::getBySale($eSale)->find(fn(\selling\Item $eItem) => (float)$eItem['vatRate'] === 5.5)->first()['id'];
	}

	// Les lignes du XML de l'avoir, sur sa vente relue avec ses articles, comme le XML la lit
	private function getLines(\selling\Sale $eSale): array {

		$eSale = \selling\SaleLib::getById($eSale['id']);
		$eSale['cItem'] = \selling\ItemLib::getBySale($eSale);

		return PassLib::getCreditNoteLines($eSale);

	}

	private function getAmounts(\selling\Sale $eSale): array {
		return array_column($this->getLines($eSale), 'amount', 'id');
	}

	// La date de chaque livraison, par position
	private function getDates(Pass $ePass): array {
		return array_column($this->getDeliveries($ePass)->getArrayCopy(), 'date', 'position');
	}

}
?>
