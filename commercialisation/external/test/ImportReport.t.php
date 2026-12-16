<?php
namespace external;

/**
 * Un rapport Z et les tickets de caisse de sa période, importés dans un ordre ou dans l'autre (décidé le
 * 2026-10-11) : le rapport importé après un ticket en retire la vente, le ticket importé après le rapport
 * se refuse. Les tickets portent la balance et le rapport du ticket d'exemple (`ImportFixtureTest`).
 *
 * Lancement : dev/test package=external file=ImportReport
 */
class ImportReportTest extends ImportFixtureTest {

	/** L'en-tête d'un ticket de caisse de la balance 1, dans le rapport du ticket d'exemple. */
	const RECEIPT = [
		'type' => 'caisse',
		'numero' => '000514',
		'date_document' => '2026-10-03',
		'tickets' => NULL,
	] + self::HEADER;

	/** Deux kilos et demi de carottes, sous la touche 14 du rapport d'exemple. */
	const RECEIPT_CARROT = [
		['14', 'Carotte Conservation', 2.500, 'kg', 10.55, 0.55, [1]],
	];

	/** Le rapport d'exemple daté, sans quoi aucun ticket ne se rattache à sa période. */
	const REPORT = ['date_document' => '2026-10-03'] + self::HEADER;

	/**
	 * Le rapport importé après un ticket de sa période garde ses lignes telles que la balance les
	 * imprime, mais sa vente ne porte que ce que le ticket n'a pas déjà vendu, et le ticket retient le
	 * rapport qui l'a retiré.
	 */
	public function testDeductByNumber(): void {

		$this->setClock(self::NOW);

		$eDocumentReceipt = $this->createReceipt(self::RECEIPT_CARROT, 10.55, 0.55);

		$this->assertEquals(Document::RECEIPT, $eDocumentReceipt['type']);
		$this->assertEquals('1', $eDocumentReceipt['scale'], 'un ticket de caisse garde sa balance');
		$this->assertEquals('20261003001', $eDocumentReceipt['report'], 'et le rapport dont il fait partie');
		$this->assertEquals(NULL, $eDocumentReceipt['tickets'], 'le nombre de tickets est celui d\'un rapport');

		ImportLib::import($eDocumentReceipt, $this->getInput(10.55));

		$eDocumentReport = $this->createDocument(header: self::REPORT);

		$this->assertTrue(DocumentLib::getDuplicate($eDocumentReport)->empty(), 'un ticket de caisse du même rapport n\'en est pas la copie (A1)');

		$cLine = LineLib::getByDocument($eDocumentReport);
		$control = DocumentLib::getControl($eDocumentReport, $cLine, $this->getStructure());
		$deduction = $control['deduction'];

		$this->assertTrue($control['ready'], 'le rapport diminué du ticket s\'importe');
		$this->assertEquals([$eDocumentReceipt['id']], $deduction['cDocument']->getIds());
		$this->assertEquals([], $deduction['blocked']);
		$this->assertEquals(1570.45, $deduction['amountIncludingVat']);
		$this->assertEquals(10.55, $deduction['amountDeducted']);
		$this->assertEquals(81.85, $deduction['vat']);
		$this->assertEquals(1570.45, $deduction['cash']);
		$this->assertEquals(0.0, $deduction['nonCash']);

		$eSale = ImportLib::import($eDocumentReport, $this->getInput(1570.45));
		$eSale = \selling\SaleLib::getById($eSale['id']);

		$this->assertEquals(1570.45, $eSale['priceIncludingVat']);
		$this->assertEquals(81.85, $eSale['vat']);

		$eItemCarrot = $this->getSaleItems($eSale)['Carotte Conservation'];

		$this->assertEquals(27.205, $eItemCarrot['number'], '29,705 kg au rapport, 2,5 kg au ticket');
		$this->assertEquals(93.48, $eItemCarrot['price']);
		$this->assertEquals(4.89, $eItemCarrot['vat']);

		$eLineCarrot = LineLib::getByDocument($eDocumentReport)->find(fn(Line $eLine) => $eLine['number'] === '14', limit: 1);

		$this->assertEquals(104.03, $eLineCarrot['amountIncludingVat'], 'la ligne lue reste ce que la balance imprime (A4)');
		$this->assertEquals(29.705, $eLineCarrot['quantity']);

		$this->assertEquals($eDocumentReport['id'], $this->getDocument($eDocumentReceipt)['deductedFrom']['id']);
		$this->assertEquals([$eDocumentReceipt['id']], DocumentLib::getDeducted($eDocumentReport)->getIds());

	}

	/**
	 * Un rapport et un ticket qui n'impriment pas leur TVA : chacun la calcule au taux du produit, et le
	 * ticket retire la sienne de la ligne du rapport, dont la vente garde la TVA de ce qui reste.
	 */
	public function testDeductWithoutVatPrinted(): void {

		$this->setClock(self::NOW);

		$eProductCarrot = $this->createProduct('Carotte');
		$eProductCauliflower = $this->createProduct('Chou-fleur');

		$eDocumentReceipt = $this->createDocument([
			['14', 'Carotte Conservation', 2.500, 'kg', 10.55, NULL, [1]],
		], [
			'numero' => '000514',
			'date_document' => '2026-10-03',
			'total' => 10.55,
			'tva' => NULL,
			'especes' => 10.55,
		] + self::RECEIPT, files: 1, settled: FALSE);

		$this->associate($eDocumentReceipt, ['Carotte Conservation' => $eProductCarrot]);

		ImportLib::import($eDocumentReceipt, $this->getInput(10.55));

		$eDocumentReport = $this->createDocument([
			['14', 'Carotte Conservation', 29.705, 'kg', 104.03, NULL, [1]],
			['26', 'Chou Fleur', 7.020, 'kg', 26.67, NULL, [1]],
		], [
			'total' => 130.70,
			'tva' => NULL,
			'especes' => 130.70,
		] + self::REPORT, files: 1, settled: FALSE);

		$cLine = $this->associate($eDocumentReport, [
			'Carotte Conservation' => $eProductCarrot,
			'Chou Fleur' => $eProductCauliflower,
		]);

		// Le taux d'une ligne de ticket sans TVA imprimée suit le profil de son produit (`DocumentLib::getVat()`),
		// que la lecture des tickets retirés doit charger
		$warnings = \dev\ErrorPhpLib::countErrors();

		$control = DocumentLib::getControl($eDocumentReport, $cLine, $this->getStructure());

		$this->assertEquals(0, \dev\ErrorPhpLib::countErrors() - $warnings, 'aucun avertissement PHP');
		$this->assertTrue($control['ready'], 'le rapport diminué du ticket s\'importe');
		$this->assertEquals([$eDocumentReceipt['id']], $control['deduction']['cDocument']->getIds());
		$this->assertEquals(120.15, $control['deduction']['amountIncludingVat']);
		$this->assertEquals(4.87, $control['deduction']['cLine'][0]['vatAmount'], '5,42 € au rapport, 0,55 € au ticket');

		$eSale = ImportLib::import($eDocumentReport, $this->getInput(120.15));
		$eSale = \selling\SaleLib::getById($eSale['id']);

		$this->assertEquals(120.15, $eSale['priceIncludingVat']);
		$this->assertEquals(6.26, $eSale['vat'], '4,87 € de carottes et 1,39 € de chou-fleur');

	}

	/**
	 * Une ligne du rapport que les tickets retirent à zéro n'entre pas dans la vente : restée à associer,
	 * elle ne bloque pas l'import, et l'écran la range à part.
	 */
	public function testDeductLineToZeroNotOpen(): void {

		$this->setClock(self::NOW);

		$eDocumentReceipt = $this->createReceipt([
			['6', 'Aubergine Violette', 5.150, 'kg', 28.35, 1.48, [1]],
		], 28.35, 1.48);

		ImportLib::import($eDocumentReceipt, $this->getInput(28.35));

		$eDocumentReport = $this->createDocument(header: self::REPORT);

		$eLineAubergine = LineLib::getByDocument($eDocumentReport)->find(fn(Line $eLine) => $eLine['number'] === '6', limit: 1);
		$eLineAubergine['free'] = FALSE;
		LineLib::update($eLineAubergine, ['free']);

		$cLine = LineLib::getByDocument($eDocumentReport);
		$control = DocumentLib::getControl($eDocumentReport, $cLine, $this->getStructure());

		if($this->assertDecorPresent(array_key_exists($eLineAubergine['position'], $control['suggestions']) === FALSE, 'la ligne retirée n\'a aucune suggestion de produit') === FALSE) {
			return;
		}

		$this->assertEquals([$eLineAubergine['position']], $control['positionsDeducted']);
		$this->assertEquals([], $control['open'], 'la ligne retirée à zéro n\'est plus à associer');
		$this->assertTrue($control['ready']);

		LineLib::fillStates($cLine, $control, $control['suggestions']);

		$this->assertEquals('deducted', $cLine[$eLineAubergine['position']]['state']);

		$eSale = ImportLib::import($eDocumentReport, $this->getInput(1552.65));

		$this->assertFalse(array_key_exists('Aubergine Violette', $this->getSaleItems(\selling\SaleLib::getById($eSale['id']))));

	}

	/**
	 * Une ligne de rapport que les tickets retirent à zéro, et qui n'imprime pas sa TVA, ne reçoit ni
	 * produit ni TVA saisie : elle ne retient pas l'écart de TVA du rapport, qui se dit sur ses autres
	 * lignes une fois leur TVA connue.
	 */
	public function testDeductLineVatUnknown(): void {

		$this->setClock(self::NOW);

		// Même mémo des réglages que `LineTest::testUpdateVatProduct()`, pour la même raison
		$hasVat = $this->eStructure->conf()['hasVat'];
		$this->eStructure->conf()['hasVat'] = TRUE;

		$eProductCarrot = $this->createProduct('Carotte', vat: 2);

		$eDocumentReceipt = $this->createReceipt([
			['6', 'Aubergine Violette', 5.150, 'kg', 28.35, 1.48, [1]],
		], 28.35, 1.48);

		ImportLib::import($eDocumentReceipt, $this->getInput(28.35));

		$eDocumentReport = $this->createDocument([
			['6', 'Aubergine Violette', 5.150, 'kg', 28.35, NULL, [1]],
			['14', 'Carotte Conservation', 29.705, 'kg', 104.03, NULL, [1]],
		], [
			'total' => 132.38,
			'tva' => 6.92,
			'especes' => 132.38,
		] + self::REPORT, files: 1, settled: FALSE);

		$cLine = $this->associate($eDocumentReport, ['Carotte Conservation' => $eProductCarrot]);
		$eLineAubergine = $cLine->find(fn(Line $eLine) => $eLine['number'] === '6', limit: 1);

		$control = DocumentLib::getControl($eDocumentReport, $cLine, $this->getStructure());

		if($this->assertDecorPresent(array_key_exists($eLineAubergine['position'], $control['suggestions']) === FALSE, 'la ligne retirée n\'a aucune suggestion de produit') === FALSE) {
			$this->eStructure->conf()['hasVat'] = $hasVat;
			return;
		}

		$this->assertTrue(DocumentLib::isVatUnprinted($eLineAubergine), 'la ligne retirée n\'imprime pas sa TVA');
		$this->assertEquals([$eLineAubergine['position']], $control['positionsDeducted']);
		$this->assertEquals([], $control['vatMissing'], 'la ligne retirée ne retient pas l\'écart de TVA');
		$this->assertEquals(5.42, $control['vat'], 'la TVA de la carotte au taux de son produit');
		$this->assertEquals(1.50, $control['vatGap']);

		$this->eStructure->conf()['hasVat'] = $hasVat;

	}

	/**
	 * Un ticket réglé par carte, retiré d'un rapport tout en espèces : ce qui dépasse du côté hors espèces
	 * se retire des espèces, et aucun règlement ne devient négatif.
	 */
	public function testDeductPaymentsCarriedOver(): void {

		$this->setClock(self::NOW);

		$eDocumentReceipt = $this->createDocument(self::RECEIPT_CARROT, [
			'total' => 10.55,
			'tva' => 0.55,
			'especes' => 0.00,
			'hors_especes' => 10.55,
		] + self::RECEIPT, files: 1);

		ImportLib::import($eDocumentReceipt, ['deliveredAt' => '2026-10-03'] + $this->getPaymentsInput([\payment\MethodLib::CARD => 10.55]));

		$eDocumentReport = $this->createDocument(header: self::REPORT);

		$deduction = DocumentLib::getControl($eDocumentReport, LineLib::getByDocument($eDocumentReport), $this->getStructure())['deduction'];

		$this->assertEquals(1570.45, $deduction['amountIncludingVat']);
		$this->assertEquals(1570.45, $deduction['cash'], 'la carte du ticket se retire des espèces du rapport');
		$this->assertEquals(0.0, $deduction['nonCash']);

	}

	/**
	 * Un ticket sans numéro d'article se retire du « Divers » de son taux, que la balance imprime sans
	 * détail quand elle ne ventile que par taux. La quantité d'un « Divers » ne bouge pas.
	 */
	public function testDeductFromRemainder(): void {

		$this->setClock(self::NOW);

		$eDocumentReceipt = $this->createReceipt([
			['', 'Prix direct', 1, 'pcs', 10.55, 0.55, [1]],
		], 10.55, 0.55);
		ImportLib::import($eDocumentReceipt, $this->getInput(10.55));

		$eDocumentReport = $this->createReportByRates(105.50, 5.50);

		$control = DocumentLib::getControl($eDocumentReport, LineLib::getByDocument($eDocumentReport), $this->getStructure());
		$cLineSale = $control['deduction']['cLine'];

		$this->assertTrue($control['ready']);
		$this->assertEquals(1, $cLineSale->count());
		$this->assertEquals(94.95, $cLineSale->first()['amountIncludingVat']);
		$this->assertEquals(4.95, $cLineSale->first()['vatAmount']);
		$this->assertEquals(1.0, $cLineSale->first()['quantity']);

	}

	/**
	 * Un ticket qui vend plus que la ligne du rapport au même numéro ne se retire pas, et ne se reporte
	 * pas sur un « Divers » : une lecture est fausse quelque part, et le rapport ne s'importe pas.
	 */
	public function testDeductBlocked(): void {

		$this->setClock(self::NOW);

		$eDocumentReceipt = $this->createReceipt([
			['14', 'Carotte Conservation', 40.000, 'kg', 147.70, 7.70, [1]],
		], 147.70, 7.70);
		ImportLib::import($eDocumentReceipt, $this->getInput(147.70));

		$eDocumentReport = $this->createDocument(header: self::REPORT);

		$control = DocumentLib::getControl($eDocumentReport, LineLib::getByDocument($eDocumentReport), $this->getStructure());

		$this->assertFalse($control['ready']);
		$this->assertEquals(1, count($control['deduction']['blocked']));
		$this->assertEquals($eDocumentReceipt['id'], $control['deduction']['blocked'][0]['eDocument']['id']);
		$this->assertEquals(1581.00, $control['deduction']['amountIncludingVat'], 'rien ne se retire en partie');
		$this->assertEquals(1581.00, $control['deduction']['cash']);

		$fw = $this->import($eDocumentReport, $this->getInput(1581.00));

		$this->assertTrue($fw->has('Document::reportDeduction'), (string)$fw);
		$this->assertEquals(Document::READ, $this->getDocument($eDocumentReport)['status']);

	}

	/**
	 * Un rapport que les tickets de sa période couvrent en entier ne laisse aucune vente à créer (CL-98).
	 */
	public function testDeductCovered(): void {

		$this->setClock(self::NOW);

		$eDocumentReceipt = $this->createReceipt([
			['', 'Prix direct', 1, 'pcs', 10.55, 0.55, [1]],
		], 10.55, 0.55);
		ImportLib::import($eDocumentReceipt, $this->getInput(10.55));

		$eDocumentReport = $this->createReportByRates(10.55, 0.55);

		$control = DocumentLib::getControl($eDocumentReport, LineLib::getByDocument($eDocumentReport), $this->getStructure());

		$this->assertTrue($control['reportCovered']);
		$this->assertFalse($control['ready']);
		$this->assertTrue($control['deduction']['cLine']->empty(), 'le « Divers » retiré à zéro sort de la vente');

		$fw = $this->import($eDocumentReport, $this->getInput(0.0));

		$this->assertTrue($fw->has('Document::reportCovered'), (string)$fw);

	}

	/**
	 * Un ticket de caisse dont le rapport Z est déjà importé est compté dans sa vente, et ne s'importe
	 * plus (règle 2).
	 */
	public function testReceiptAfterReport(): void {

		$this->setClock(self::NOW);

		$eDocumentReport = $this->createDocument(header: self::REPORT);
		ImportLib::import($eDocumentReport, $this->getInput(1581.00));

		$eDocumentReceipt = $this->createReceipt(self::RECEIPT_CARROT, 10.55, 0.55);

		$control = DocumentLib::getControl($eDocumentReceipt, LineLib::getByDocument($eDocumentReceipt), $this->getStructure());

		$this->assertEquals($eDocumentReport['id'], $control['reportImported']['id']);
		$this->assertFalse($control['ready']);

		$fw = $this->import($eDocumentReceipt, $this->getInput(10.55));

		$this->assertTrue($fw->has('Document::reportImported'), (string)$fw);
		$this->assertEquals(Document::READ, $this->getDocument($eDocumentReceipt)['status']);

	}

	/**
	 * Un rapport Z dont la vente est annulée ne compte plus aucun ticket de sa période, qui s'importe de
	 * nouveau, comme un ticket dont la vente est annulée ne se retire plus d'un rapport (A3).
	 */
	public function testReceiptAfterReportCanceled(): void {

		$this->setClock(self::NOW);

		$eDocumentReport = $this->createDocument(header: self::REPORT);
		$eSale = ImportLib::import($eDocumentReport, $this->getInput(1581.00));

		\selling\SaleLib::updatePreparationStatusCollection(new \Collection([\selling\SaleLib::getById($eSale['id'])]), \selling\Sale::CANCELED);

		$eDocumentReceipt = $this->createReceipt(self::RECEIPT_CARROT, 10.55, 0.55);

		$control = DocumentLib::getControl($eDocumentReceipt, LineLib::getByDocument($eDocumentReceipt), $this->getStructure());

		$this->assertTrue($control['reportImported']->empty(), 'le rapport dont la vente est annulée ne compte plus le ticket');

	}

	/**
	 * Une date de document n'a pas d'heure : un ticket vendu le jour où le rapport précédent est clos
	 * appartient au rapport suivant, qui le retire. C'est le numéro de rapport qui sépare les deux.
	 */
	public function testDeductSameDayAsPreviousReport(): void {

		$this->setClock(self::NOW);

		// Le rapport précédent n'a besoin que d'être importé et daté pour borner la période : sans build(),
		// qui jugerait une saisie, et sans vente, que la borne ne lit pas
		$eDocumentReportPrevious = $this->createDocument(header: ['rapport' => '20261002001', 'date_document' => '2026-10-02'] + self::HEADER);
		$eDocumentReportPrevious['status'] = Document::IMPORTED;
		DocumentLib::update($eDocumentReportPrevious, ['status']);

		$eDocumentReceipt = $this->createReceipt(self::RECEIPT_CARROT, 10.55, 0.55, '2026-10-02');
		ImportLib::import($eDocumentReceipt, $this->getInput(10.55, '2026-10-02'));

		$eDocumentReport = $this->createDocument(header: self::REPORT);

		$deduction = DocumentLib::getControl($eDocumentReport, LineLib::getByDocument($eDocumentReport), $this->getStructure())['deduction'];

		$this->assertEquals([$eDocumentReceipt['id']], $deduction['cDocument']->getIds(), 'le ticket du jour où le rapport précédent est clos appartient au rapport suivant');

	}

	/**
	 * Un compteur de rapports revient à zéro quand la balance est remise à zéro (A2) : un ticket au même
	 * numéro de rapport, mais d'avant la période du rapport, n'en est pas retiré. La période commence à
	 * la clôture du rapport importé précédent de la balance, sinon 31 jours avant.
	 */
	public function testDeductOutOfPeriod(): void {

		$this->setClock(self::NOW);

		$eDocumentReceiptOld = $this->createReceipt(self::RECEIPT_CARROT, 10.55, 0.55, '2026-08-20');
		ImportLib::import($eDocumentReceiptOld, $this->getInput(10.55, '2026-08-20'));

		$eDocumentReceiptBefore = $this->createReceipt(self::RECEIPT_CARROT, 10.55, 0.55, '2026-09-25', '000515');
		ImportLib::import($eDocumentReceiptBefore, $this->getInput(10.55, '2026-09-25'));

		$eDocumentReport = $this->createDocument(header: self::REPORT);

		$deduction = DocumentLib::getControl($eDocumentReport, LineLib::getByDocument($eDocumentReport), $this->getStructure())['deduction'];

		$this->assertEquals([$eDocumentReceiptBefore['id']], $deduction['cDocument']->getIds(), 'à plus de 31 jours, le ticket est hors période');

		// Le rapport précédent n'a besoin que d'être importé et daté pour borner la période : sans build(),
		// qui jugerait une saisie, et sans vente, que la borne ne lit pas
		$eDocumentReportPrevious = $this->createDocument(header: ['rapport' => '20260928001', 'date_document' => '2026-09-28'] + self::HEADER);
		$eDocumentReportPrevious['status'] = Document::IMPORTED;
		DocumentLib::update($eDocumentReportPrevious, ['status']);

		$deduction = DocumentLib::getControl($eDocumentReport, LineLib::getByDocument($eDocumentReport), $this->getStructure())['deduction'];

		$this->assertTrue($deduction['cDocument']->empty(), 'avant la clôture du rapport précédent, le ticket est hors période');

	}

	/**
	 * Un ticket dont la vente est annulée ne compte plus dans aucune vente : le rapport ne le retire pas
	 * (A3).
	 */
	public function testDeductSaleCanceled(): void {

		$this->setClock(self::NOW);

		$eDocumentReceipt = $this->createReceipt(self::RECEIPT_CARROT, 10.55, 0.55);
		$eSale = ImportLib::import($eDocumentReceipt, $this->getInput(10.55));

		\selling\SaleLib::updatePreparationStatusCollection(new \Collection([\selling\SaleLib::getById($eSale['id'])]), \selling\Sale::CANCELED);

		$this->assertEquals(\selling\Sale::CANCELED, \selling\SaleLib::getById($eSale['id'])['preparationStatus']);

		$eDocumentReport = $this->createDocument(header: self::REPORT);

		$deduction = DocumentLib::getControl($eDocumentReport, LineLib::getByDocument($eDocumentReport), $this->getStructure())['deduction'];

		$this->assertTrue($deduction['cDocument']->empty());
		$this->assertEquals(1581.00, $deduction['amountIncludingVat']);

	}

	/**
	 * Un ticket importé pour un client professionnel n'est pas sécurisé : sa vente remise en brouillon se
	 * supprime, et le rapport ne retire plus le ticket. Il s'importe entier (CL-101).
	 */
	public function testDeductSaleDeleted(): void {

		$this->setClock(self::NOW);

		$eDocumentReceipt = $this->createDocument(self::RECEIPT_CARROT, ['total' => 10.55, 'tva' => 0.55, 'especes' => 10.55] + self::RECEIPT, files: 1, eCustomer: $this->createCustomer(\selling\Customer::PRO, NULL));
		$eSale = ImportLib::import($eDocumentReceipt, ['deliveredAt' => '2026-10-03', 'method' => [], 'amountIncludingVat' => []]);

		$eDocumentReport = $this->createDocument(header: self::REPORT);

		$this->assertEquals(1, DocumentLib::getControl($eDocumentReport, LineLib::getByDocument($eDocumentReport), $this->getStructure())['deduction']['cDocument']->count(), 'le ticket se retire tant que sa vente existe');

		\selling\SaleLib::updatePreparationStatusCollection(new \Collection([\selling\SaleLib::getById($eSale['id'])]), \selling\Sale::DRAFT);
		\selling\SaleLib::delete(\selling\SaleLib::getById($eSale['id']));

		$this->assertTrue(\selling\SaleLib::getById($eSale['id'])->empty(), 'la vente du professionnel est supprimée');

		$deduction = DocumentLib::getControl($eDocumentReport, LineLib::getByDocument($eDocumentReport), $this->getStructure())['deduction'];

		$this->assertTrue($deduction['cDocument']->empty(), 'le ticket dont la vente est supprimée ne se retire pas');
		$this->assertEquals(1581.00, $deduction['amountIncludingVat']);

		$fw = $this->import($eDocumentReport, $this->getInput(1581.00));

		$this->assertTrue($fw->ok(), (string)$fw);
		$this->assertEquals(1581.00, \selling\SaleLib::getById($this->getDocument($eDocumentReport)['sale'])['priceIncludingVat'], 'le rapport s\'importe entier');

	}

	/**
	 * Un ticket de caisse de la balance 1 dans le rapport d'exemple, réglé en espèces.
	 */
	private function createReceipt(array $articles, float $total, float $vat, string $date = '2026-10-03', string $number = '000514'): Document {

		return $this->createDocument($articles, [
			'numero' => $number,
			'date_document' => $date,
			'total' => $total,
			'tva' => $vat,
			'especes' => $total,
		] + self::RECEIPT, files: 1);

	}

	/**
	 * Le rapport d'exemple tel qu'une balance l'imprime quand elle ne ventile que par taux : un seul
	 * « Divers » à 5,5 %.
	 */
	private function createReportByRates(float $total, float $vat): Document {

		return $this->readDocument([
			'type' => 'balance',
			'date_document' => '2026-10-03',
			'balance' => '1',
			'rapport' => '20261003001',
			'total' => $total,
			'tva' => $vat,
			'tva_par_taux' => [
				['taux' => 5.5, 'base' => round($total - $vat, 2), 'tva' => $vat],
			],
			'especes' => $total,
			'hors_especes' => 0.00,
		], []);

	}

	private function getStructure(): \structure\Structure {
		return \structure\StructureLib::getById($this->eStructure['id']);
	}

	private function getInput(float $amount, string $deliveredAt = '2026-10-03'): array {
		return ['deliveredAt' => $deliveredAt] + $this->getPaymentsInput([\payment\MethodLib::CASH => $amount]);
	}

	/**
	 * Un import qui doit être refusé, sans lever : le refus se lit dans le `FailWatch` rendu.
	 */
	private function import(Document $eDocument, array $input): \FailWatch {

		$fw = new \FailWatch();

		try {
			ImportLib::import($eDocument, $input);
		} catch(\FailAction) {
		}

		return $fw;

	}

}
