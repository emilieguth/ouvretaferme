<?php
namespace external;

/**
 * La lecture d'un ticket de balance, son contrôle et son import en une vente, sur le ticket d'exemple
 * (`ImportFixtureTest`). Les refus éprouvés ici sont tous levés avant la moindre écriture : la
 * transaction de la méthode reste ouverte et annule le reste.
 *
 * Lancement : dev/test package=external file=Import
 */
class ImportTest extends ImportFixtureTest {

	public function testReadExample(): void {

		$this->setClock(self::NOW);

		$eDocument = $this->createDocument();

		$this->assertEquals(Document::READ, $eDocument['status']);
		$this->assertEquals('1', $eDocument['scale']);
		$this->assertEquals('20261003001', $eDocument['report']);
		$this->assertEquals('2026-10-03', $eDocument['date'], 'la date se tire du numéro de rapport');
		$this->assertEquals(1581.00, $eDocument['amountIncludingVat']);
		$this->assertEquals(82.40, $eDocument['vat']);
		$this->assertEquals(183, $eDocument['tickets']);

		$cLine = LineLib::getByDocument($eDocument);

		// 30 lignes au ticket, 9 lues deux fois sur des photos qui se chevauchent, 2 à zéro
		$this->assertEquals(28, $cLine->count(), 'lignes reprises : '.implode(', ', $cLine->getColumn('label')));
		$this->assertEquals(['Prix direct', 'Prix direct'], array_slice($cLine->getColumn('label'), 0, 2), 'les deux « Prix direct » sont deux lignes, l\'une au poids et l\'autre à la pièce');

		$control = DocumentLib::getControl($eDocument, $cLine, $this->eStructure);

		$this->assertEquals(1581.00, $control['amount']);
		$this->assertEquals(0.0, $control['amountGap']);
		$this->assertEquals(82.40, $control['vat']);
		$this->assertEquals(0.0, $control['vatGap']);
		$this->assertEquals([5.5], array_values(array_unique($control['rates'])), 'chaque ligne est à 5,5 %');
		$this->assertTrue($control['ready']);

	}

	public function testReadFutureReport(): void {

		$this->setClock('2026-10-02 10:00:00');

		$eDocument = $this->createDocument();

		$this->assertEquals(NULL, $eDocument['date'], 'une date de rapport à venir n\'est pas proposée');

	}

	public function testFiles(): void {

		$fw = new \FailWatch();

		FileLib::build('du texte', 0);

		$this->assertTrue($fw->has('File::type'), (string)$fw);

		$fw = new \FailWatch();

		DocumentLib::create(new Document(), new \Collection());

		$this->assertTrue($fw->has('Document::files.count'), (string)$fw);

		$fw = new \FailWatch();

		$cFile = new \Collection();

		for($position = 0; $position <= ExternalSetting::FILES_MAX; $position++) {
			$cFile[] = FileLib::build(base64_decode(self::PNG), $position);
		}

		DocumentLib::create(new Document(), $cFile);

		$this->assertTrue($fw->has('Document::files.count'), (string)$fw);

	}

	/**
	 * Une photo oubliée : les lignes de la dernière ne sont pas lues, et un « Divers » sans produit en
	 * prend le montant pour que le ticket tombe juste. Le saut de numéros reste ce qui signale la photo.
	 */
	public function testMissingFile(): void {

		$this->setClock(self::NOW);

		$articles = array_values(array_filter(self::ARTICLES, fn(array $article) => $article[6] !== [3]));

		$eDocument = $this->createDocument($articles);

		$cLine = LineLib::getByDocument($eDocument);
		$cLineRemainder = $cLine->find(fn(Line $eLine) => str_starts_with($eLine['label'], new LineUi()->getLabelRemainder(NULL)));

		$this->assertEquals(round(35.89 + 86.97 + 170.16 + 99.54, 2), round($cLineRemainder->sum('amountIncludingVat'), 2), 'le « Divers » prend les lignes de la photo oubliée');
		$this->assertEquals(0.0, DocumentLib::getControl($eDocument, $cLine, $this->eStructure)['amountGap']);
		$this->assertTrue(DocumentLib::getNumberJump($cLine) !== NULL, 'les numéros sautent là où manque la photo');

	}

	/**
	 * L'import de ventes est ouvert à toute structure réelle depuis le 2026-11-16, F2 du décor comprise, et
	 * fermé à une structure de formation (`acceptRealService()`).
	 */
	public function testOpenToRealStructures(): void {

		$eStructureOther = \structure\StructureLib::getById(\structure\FixtureLib::F2);

		$this->assertTrue(ExternalSetting::isEnabled($eStructureOther), 'F2 ne voit pas l\'import');

		$eStructureTraining = clone $this->eStructure;
		$eStructureTraining['producerType'] = \structure\Structure::TRAINING;

		$this->assertFalse(ExternalSetting::isEnabled($eStructureTraining), 'une structure de formation voit l\'import');
		$this->assertFalse(ExternalSetting::acceptStructure($eStructureTraining), 'une structure de formation dépose un ticket');

	}

	public function testVatOutsideRates(): void {

		$this->setClock(self::NOW);

		$articles = self::ARTICLES;
		$articles[6][5] = 7.50;

		$eDocument = $this->createDocument($articles, ['tva' => 84.46] + self::HEADER);

		$control = DocumentLib::getControl($eDocument, LineLib::getByDocument($eDocument), $this->eStructure);

		// 7,50 € de TVA sur 96,53 € hors TVA font 7,77 % : aucun taux de la structure à un point près
		$this->assertEquals(NULL, $control['rates'][4], 'Carotte Conservation');
		$this->assertEquals(0.0, $control['amountGap']);
		$this->assertEquals(0.0, $control['vatGap']);
		$this->assertFalse($control['ready']);

		$fw = $this->import($eDocument, $this->getInput());

		$this->assertTrue($fw->has('Document::rate'), (string)$fw);
		$this->assertFalse($fw->has('Document::controlAmount') or $fw->has('Document::controlVat'), 'un taux introuvable est dit faux sur les totaux');

	}

	/**
	 * Un ticket de balance dont la lecture laisse un doute s'importe quand ses totaux tombent juste :
	 * l'écran marque les chiffres en cause et l'utilisateur les corrige s'il le faut. Seul un article
	 * pesé lu sans poids retient l'import, sa ligne de vente étant fausse sous des totaux justes.
	 */
	public function testDoubts(): void {

		$this->setClock(self::NOW);

		$articles = self::ARTICLES;
		[$articles[4], $articles[5]] = [$articles[5], $articles[4]];

		$eDocument = $this->createDocument($articles);

		$control = DocumentLib::getControl($eDocument, LineLib::getByDocument($eDocument), $this->eStructure);

		$this->assertEquals(['numbers' => ['from' => 9, 'to' => 6, 'position' => 3]], $control['doubts']);
		$this->assertEquals(0.0, $control['amountGap']);
		$this->assertTrue($control['ready'], 'un numéro qui recule se marque sans retenir l\'import');

		$articles = self::ARTICLES;
		$articles[6][2] = 0.0;

		$eDocument = $this->createDocument($articles);

		$control = DocumentLib::getControl($eDocument, LineLib::getByDocument($eDocument), $this->eStructure);

		$this->assertEquals(['weight' => ['Carotte Conservation']], $control['doubts']);
		$this->assertEquals(0.0, $control['amountGap']);
		$this->assertFalse($control['ready']);

		$fw = $this->import($eDocument, $this->getInput());

		$this->assertTrue($fw->has('Document::weight'), (string)$fw);
		$this->assertFalse($fw->has('Document::controlAmount') or $fw->has('Document::controlVat'), 'un poids non lu est dit faux sur les totaux');

	}

	/**
	 * Un total que la lecture n'a pas trouvé ne se complète pas : le ticket se redépose (R-08b, CL-60).
	 */
	public function testUnread(): void {

		$this->setClock(self::NOW);

		$eDocument = $this->createDocument(header: ['total' => NULL] + self::HEADER);

		$this->assertTrue(DocumentLib::getControl($eDocument, LineLib::getByDocument($eDocument), $this->eStructure)['unread'], 'total non lu');

		$fw = $this->import($eDocument, $this->getInput());

		$this->assertTrue($fw->has('Document::unread'), (string)$fw);
		$this->assertFalse($fw->has('Document::controlAmount') or $fw->has('Document::controlVat'), 'un total non lu est dit faux sur les totaux');

		$eDocument = $this->createDocument(header: ['tva' => NULL] + self::HEADER);

		$fw = $this->import($eDocument, $this->getInput());

		$this->assertTrue($fw->has('Document::unreadVat'), 'TVA totale non lue sous des lignes qui en portent : '.$fw);

	}

	/**
	 * Un ticket qui n'imprime de TVA ni au total ni sur ses lignes se contrôle sur ses seuls montants
	 * (R-08b, CL-61).
	 */
	public function testWithoutVat(): void {

		$this->setClock(self::NOW);

		$articles = array_map(fn(array $article) => array_replace($article, [5 => 0.0]), self::ARTICLES);

		$eDocument = $this->createDocument($articles, ['tva' => NULL] + self::HEADER);

		$control = DocumentLib::getControl($eDocument, LineLib::getByDocument($eDocument), $this->eStructure);

		$this->assertFalse($control['unread']);
		$this->assertEquals([0.0], array_values(array_unique($control['rates'])), 'lignes sans TVA');
		$this->assertTrue($control['ready'], 'contrôlé sur les montants seuls');

		$fw = $this->import($eDocument, $this->getInput());

		$this->assertTrue($fw->ok(), (string)$fw);

	}

	/**
	 * Un ticket qui n'imprime aucune TVA, sur une structure assujettie : chaque ligne prend le taux de son
	 * produit, associé ou suggéré, et sa TVA se calcule depuis ce taux (décidé le 2026-10-12). Une ligne
	 * à associer le reste sans être en erreur ; un article sans produit n'a pas de taux, et bloque l'import
	 * jusqu'à ce que sa TVA soit saisie.
	 */
	public function testVatFromProduct(): void {

		$this->setClock(self::NOW);

		$this->createProduct('Carotte');
		$eProductCauliflower = $this->createProduct('Chou-fleur', vat: 4);

		$eDocument = $this->createDocument(self::ARTICLES_WITHOUT_VAT, self::HEADER_WITHOUT_VAT, files: 1, settled: FALSE);

		$this->associate($eDocument, ['Chou Fleur' => $eProductCauliflower]);

		$cLine = LineLib::getByDocument($eDocument);
		$positions = array_flip($cLine->getColumn('label'));

		$control = DocumentLib::getControl($eDocument, $cLine, $this->eStructure);

		$this->assertFalse($control['unread'], 'un ticket sans TVA imprimée se lit');
		$this->assertEquals(5.5, $control['rates'][$positions['Carotte Conservation']], 'le taux du produit suggéré');
		$this->assertEquals(20.0, $control['rates'][$positions['Chou Fleur']], 'le taux du produit associé');
		$this->assertEquals(2.55, $control['vat'], '0,55 € et 2,00 € calculés depuis les taux');
		$this->assertEquals([$positions['Fraises']], $control['open']);
		$this->assertEquals([], $control['rateUnknown'], 'une ligne à associer n\'est pas en erreur');
		$this->assertEquals(0.0, $cLine[$positions['Carotte Conservation']]['vatAmount'], 'les lignes de l\'appelant restent celles lues');

		$eLineStrawberry = $cLine[$positions['Fraises']];
		$eLineStrawberry['free'] = TRUE;
		LineLib::update($eLineStrawberry, ['free']);

		$cLine = LineLib::getByDocument($eDocument);
		$control = DocumentLib::getControl($eDocument, $cLine, $this->eStructure);

		$this->assertEquals([$positions['Fraises']], $control['rateUnknown'], 'un article sans produit n\'a pas de taux');
		$this->assertFalse($control['ready']);

		LineLib::fillStates($cLine, $control, $control['suggestions']);

		$this->assertEquals('error', $cLine[$positions['Fraises']]['state']);
		$this->assertTrue($cLine[$positions['Fraises']]['vatUnprinted']);
		$this->assertEquals(NULL, $cLine[$positions['Fraises']]['rateApparent'], 'la TVA nulle de la lecture ne désigne aucun taux');
		$this->assertEquals(2.00, $cLine[$positions['Chou Fleur']]['vatAmount'], 'l\'écran montre la TVA calculée');

		$fw = $this->import($eDocument, $this->getInput(payments: [\payment\MethodLib::CASH => 35.05]));

		$this->assertTrue($fw->has('Document::rate'), (string)$fw);

		$eLineStrawberry = LineLib::getByDocument($eDocument)[$positions['Fraises']];
		$eLineStrawberry['vatAmount'] = 0.65;
		LineLib::update($eLineStrawberry, ['vatAmount']);

		$fw = $this->import($eDocument, $this->getInput(payments: [\payment\MethodLib::CASH => 35.05]));

		$this->assertTrue($fw->ok(), (string)$fw);

		$eSale = \selling\SaleLib::getById($this->getDocument($eDocument)['sale']['id']);
		$items = $this->getSaleItems($eSale);

		$this->assertEquals(3.20, $eSale['vat']);
		$this->assertEquals([5.5, 0.55], [$items['Carotte']['vatRate'], $items['Carotte']['vat']]);
		$this->assertEquals([20.0, 2.00], [$items['Chou-fleur']['vatRate'], $items['Chou-fleur']['vat']]);
		$this->assertEquals([5.5, 0.65], [$items['Fraises']['vatRate'], $items['Fraises']['vat']], 'la TVA saisie donne son taux');

	}

	/**
	 * Sur un document hors taxes, le total imprimé est le montant hors taxes : une TVA calculée sur les
	 * lignes le contredirait. Une ligne qui n'imprime pas sa TVA y est à corriger, même associée.
	 */
	public function testVatFromProductExcluding(): void {

		$this->setClock(self::NOW);

		$eProductCarrot = $this->createProduct('Carotte');

		$eDocument = $this->createDocument([
			['14', 'Carotte Conservation', 2.500, 'kg', 10.00, NULL, [1]],
		], ['base' => 'ht', 'total' => 10.00, 'especes' => 10.00] + self::HEADER_WITHOUT_VAT, files: 1, settled: FALSE);

		$cLine = $this->associate($eDocument, ['Carotte Conservation' => $eProductCarrot]);

		$control = DocumentLib::getControl($eDocument, $cLine, $this->eStructure);

		$this->assertEquals([0], $control['rateUnknown'], 'le taux du produit ne vaut pas sur un document hors taxes');
		$this->assertEquals(0.0, $control['amountGap'], 'le total hors taxes n\'est pas contredit');

		$fw = $this->import($eDocument, $this->getInput(payments: [\payment\MethodLib::CASH => 10.00]));

		$this->assertTrue($fw->has('Document::rate'), (string)$fw);

		$eLine = $cLine[0];
		$eLine['vatAmount'] = 0.55;
		LineLib::update($eLine, ['vatAmount']);

		$fw = $this->import($this->getDocument($eDocument), $this->getInput(payments: [\payment\MethodLib::CASH => 10.00]));

		$this->assertTrue($fw->ok(), 'la TVA saisie sur la seule ligne la débloque : '.(string)$fw);

	}

	/**
	 * Une TVA saisie sur la dernière ligne qui n'imprimait pas la sienne ne fait pas passer le ticket pour
	 * un document dont la TVA totale n'est pas lue : le constat est figé à la lecture (`vatPrinted`).
	 */
	public function testVatTypedOnEveryLine(): void {

		$this->setClock(self::NOW);

		$eDocument = $this->createDocument([
			['14', 'Carotte Conservation', 2.500, 'kg', 10.55, NULL, [1]],
		], ['total' => 10.55, 'especes' => 10.55] + self::HEADER_WITHOUT_VAT, files: 1);

		$this->assertFalse($eDocument['vatPrinted']);

		$eLine = LineLib::getByDocument($eDocument)->first();
		$eLine['vatAmount'] = 0.55;
		LineLib::update($eLine, ['vatAmount']);

		$fw = $this->import($this->getDocument($eDocument), $this->getInput(payments: [\payment\MethodLib::CASH => 10.55]));

		$this->assertTrue($fw->ok(), (string)$fw);

		$eSale = \selling\SaleLib::getById($this->getDocument($eDocument)['sale']['id']);

		$this->assertEquals(0.55, $eSale['vat']);

	}

	/**
	 * Un ticket qui imprime la TVA d'une ligne sans imprimer son total ne se contrôle pas sans TVA : la
	 * TVA totale reste à lire, même si une autre ligne n'imprime pas la sienne (CL-60).
	 */
	public function testVatPrintedOnSomeLines(): void {

		$this->setClock(self::NOW);

		$this->createProduct('Carotte');
		$this->createProduct('Fraises', vat: 4);

		$eDocument = $this->createDocument([
			['14', 'Carotte Conservation', 2.500, 'kg', 10.55, 0.55, [1]],
			['', 'Fraises', 1.000, 'kg', 12.50, NULL, [1]],
		], ['total' => 23.05, 'especes' => 23.05] + self::HEADER_WITHOUT_VAT, files: 1, settled: FALSE);

		$this->assertTrue($eDocument['vatPrinted']);

		$control = DocumentLib::getControl($eDocument, LineLib::getByDocument($eDocument), $this->eStructure);

		$this->assertTrue($control['unread']);

		$fw = $this->import($eDocument, $this->getInput(payments: [\payment\MethodLib::CASH => 23.05]));

		$this->assertTrue($fw->has('Document::unreadVat'), (string)$fw);

	}

	/**
	 * Un ticket qui imprime une TVA nulle sur chaque ligne, sans total, se contrôle sans TVA comme avant
	 * `vatPrinted` : ses lignes gardent la TVA qu'elles impriment.
	 */
	public function testVatPrintedZero(): void {

		$this->setClock(self::NOW);

		$eDocument = $this->createDocument([
			['14', 'Carotte Conservation', 2.500, 'kg', 10.55, 0.00, [1]],
		], ['total' => 10.55, 'especes' => 10.55] + self::HEADER_WITHOUT_VAT, files: 1);

		$this->assertFalse($eDocument['vatPrinted']);

		$fw = $this->import($eDocument, $this->getInput(payments: [\payment\MethodLib::CASH => 10.55]));

		$this->assertTrue($fw->ok(), (string)$fw);

		$eSale = \selling\SaleLib::getById($this->getDocument($eDocument)['sale']['id']);

		$this->assertEquals(0.0, $eSale['vat']);

	}

	/**
	 * Un client exonéré de TVA ne reçoit pas la vente d'un ticket qui n'imprime pas sa TVA : elle porte
	 * celle de ses produits (CL-66).
	 */
	public function testVatFromProductCustomerExempt(): void {

		$this->setClock(self::NOW);

		$eProductCarrot = $this->createProduct('Carotte');
		$eCustomer = $this->createCustomer(\selling\Customer::PRO, NULL, vatApplication: \selling\Customer::INTRACOM);

		$eDocument = $this->createDocument([
			['14', 'Carotte Conservation', 2.500, 'kg', 10.55, NULL, [1]],
		], ['total' => 10.55, 'especes' => 10.55] + self::HEADER_WITHOUT_VAT, files: 1, settled: FALSE, eCustomer: $eCustomer);

		$this->associate($eDocument, ['Carotte Conservation' => $eProductCarrot]);

		$fw = $this->import($eDocument, $this->getInput(payments: [\payment\MethodLib::CASH => 10.55]));

		$this->assertTrue($fw->has('Document::customer.exempt'), (string)$fw);
		$this->assertEquals(0, \selling\Sale::model()->whereCustomer($eCustomer)->count(), 'une vente a été écrite');

	}


	public function testImport(): void {

		$this->setClock(self::NOW);

		$eDocument = $this->createDocument();

		$eProductCarrot = $this->createProduct('Carotte');
		$eProductRadish = $this->createProduct('Radis', 'bunch');
		$eProductSalad = $this->createProduct('Salade', 'one');

		$cLine = $this->associate($eDocument, [
			'Carotte Conservation' => $eProductCarrot,
			'Radis Botte' => $eProductRadish,
			'Salade Piece' => $eProductSalad,
		]);

		$eSale = ImportLib::import($eDocument, $this->getInput(payments: [\payment\MethodLib::CASH => 1500.00, \payment\MethodLib::CARD => 81.00]));

		$eSale = \selling\SaleLib::getById($eSale['id']);

		$this->assertEquals(\selling\Sale::SALE, $eSale['profile'], 'une vente ordinaire, pas un marché (R-29)');
		$this->assertTrue($eSale['marketParent']->empty());
		$this->assertEquals($this->getCustomer()['id'], $eSale['customer']['id'], 'le client choisi au dépôt (C1)');
		$this->assertEquals(\selling\Sale::DELIVERED, $eSale['preparationStatus']);
		$this->assertEquals('2026-10-03', $eSale['deliveredAt']);
		$this->assertTrue($eSale['imported']);
		$this->assertEquals(1581.00, $eSale['priceIncludingVat']);

		// La TVA imprimée fait foi (R-23) : calculée depuis les taux, elle donnerait 82,42 €
		$this->assertEquals(82.40, $eSale['vat']);
		$this->assertEquals(82.40, round(array_sum(array_column($eSale['vatByRate'], 'vat')), 2), 'la TVA par taux, que lisent la précomptabilité et le FEC');

		$eDocument = $this->getDocument($eDocument);

		$this->assertEquals(Document::IMPORTED, $eDocument['status']);
		$this->assertEquals($eSale['id'], $eDocument['sale']['id']);
		$this->assertEquals('2026-10-03', $eDocument['date'], 'le ticket garde la date de la vente');
		$this->assertEquals(3, FileLib::getByDocument($eDocument)->count(), 'les photos restent à l\'import, R-04 étant amendée le 06/10/2026');

		// Un article par ligne, dans l'ordre du ticket (R-29), le nom du produit sur une ligne associée
		$names = [];

		foreach($cLine as $eLine) {
			$names[] = $eLine['product']->notEmpty() ? $eLine['product']['name'] : $eLine['label'];
		}

		$this->assertEquals($names, \selling\Item::model()->select('name')->whereSale($eSale)->sort(['id' => SORT_ASC])->getCollection()->getColumn('name'));

		$items = $this->getSaleItems($eSale);

		$eItemSalad = $items[$eProductSalad['name']];

		$this->assertEquals(67.0, $eItemSalad['number']);
		$this->assertEquals(86.97, $eItemSalad['price'], 'le montant du ticket fait foi (R-20)');
		$this->assertEquals(5.5, $eItemSalad['vatRate']);
		$this->assertEquals(4.67, $eItemSalad['vat'], 'la TVA imprimée de la ligne');
		$this->assertEquals($eProductSalad['id'], $eItemSalad['product']['id']);

		$this->assertEquals(104.03, $items[$eProductCarrot['name']]['price']);
		$this->assertEquals(29.705, $items[$eProductCarrot['name']]['number']);
		$this->assertEquals(23.0, $items[$eProductRadish['name']]['number']);

		// Le prix unitaire au centime quand il redonne le montant, à quatre décimales sinon
		$this->assertEquals(1.80, $items[$eProductRadish['name']]['unitPrice'], '41,40 € pour 23 bottes');
		$this->assertEquals(\selling\Item::PRICE, $items[$eProductRadish['name']]['locked']);
		$this->assertEquals(1.2981, $eItemSalad['unitPrice'], 'aucun prix au centime ne redonne 86,97 € pour 67 salades');
		$this->assertEquals(\selling\Item::UNIT_PRICE, $eItemSalad['locked']);

		$cPayment = \payment\Payment::model()
			->select(['amountIncludingVat', 'method' => ['fqn'], 'status', 'paidAt'])
			->whereSale($eSale)
			->getCollection();

		$payments = [];

		foreach($cPayment as $ePayment) {
			$payments[$ePayment['method']['fqn']] = $ePayment['amountIncludingVat'];
			$this->assertEquals(\payment\Payment::PAID, $ePayment['status']);
			$this->assertEquals('2026-10-03', $ePayment['paidAt'], 'un règlement est daté de la vente, pas du jour de l\'import');
		}

		ksort($payments);

		// Le virement « non payé » que la création pose au moyen par défaut du client est remplacé
		$this->assertEquals([\payment\MethodLib::CARD => 81.00, \payment\MethodLib::CASH => 1500.00], $payments);
		$this->assertEquals(\selling\Sale::PAID, $eSale['paymentStatus']);

		// Les associations retenues valent pour le ticket suivant (R-13), « sans produit » compris (R-15b)
		$eDocumentNext = $this->createDocument(header: ['rapport' => '20261004001', 'tickets' => 12] + self::HEADER, settled: FALSE);

		$cLineNext = LineLib::getByDocument($eDocumentNext);

		$products = [];

		foreach($cLineNext as $eLine) {
			if($eLine['product']->notEmpty()) {
				$products[$eLine['label']] = $eLine['product']['id'];
			}
		}

		ksort($products);

		$this->assertEquals([
			'Carotte Conservation' => $eProductCarrot['id'],
			'Radis Botte' => $eProductRadish['id'],
			'Salade Piece' => $eProductSalad['id'],
		], $products);

		$this->assertEquals([], DocumentLib::getControl($eDocumentNext, $cLineNext, $this->eStructure)['open'], 'les lignes réglées « sans produit » reviennent à associer au ticket suivant');

	}

	/**
	 * Le prix unitaire au centime d'une ligne : le plus rond de ceux qui redonnent son montant par le
	 * calcul de la vente, le plus proche du quotient dans un même palier, aucun quand le montant ne se
	 * retrouve pas au centime.
	 */
	public function testGetUnitPrice(): void {

		$this->assertEquals(12.00, ImportLib::getUnitPrice(3.46, 0.288), 'une pesée à 12,00 €/kg et non 12,0139');
		$this->assertEquals(2.37, ImportLib::getUnitPrice(2.37, 1.0), 'une seule unité');
		$this->assertEquals(15.00, ImportLib::getUnitPrice(0.03, 0.002), 'plusieurs prix ronds, le plus proche du quotient');
		$this->assertEquals(5000.00, ImportLib::getUnitPrice(5.00, 0.001), 'une quantité infime');
		$this->assertEquals(1.25, ImportLib::getUnitPrice(1.25, 1.0), 'un prix au centime n\'est pas arrondi au palier');
		$this->assertEquals(0.10, ImportLib::getUnitPrice(0.05, 0.5), 'un produit qui tombe sur un demi-centime');
		$this->assertEquals(13.00, ImportLib::getUnitPrice(1.00, 0.077), 'une petite pesée prend le prix le plus rond qui redonne le montant');
		$this->assertEquals(NULL, ImportLib::getUnitPrice(86.97, 67.0), 'aucun prix au centime');
		$this->assertEquals(NULL, ImportLib::getUnitPrice(0.0, 1.0), 'un montant nul');
		$this->assertEquals(NULL, ImportLib::getUnitPrice(-2.50, 1.0), 'un montant négatif');
		$this->assertEquals(NULL, ImportLib::getUnitPrice(2.50, 0.0), 'une quantité nulle');

	}

	/**
	 * Deux lignes associées au même produit restent deux articles, chacune à son taux : la vente se relit
	 * contre le ticket ligne à ligne (R-29), et le contrôle n'a plus de conflit de taux à refuser. Une
	 * ligne libre sans quantité, que la balance imprime pour un article au prix seul, compte une unité.
	 */
	public function testImportSameProduct(): void {

		$this->setClock(self::NOW);

		$eProductCarrot = $this->createProduct('Carotte');

		$eDocument = $this->createDocument([
			['14', 'Carotte Conservation', 29.705, 'kg', 104.03, 5.44, [1]],
			['15', 'Carotte Botte', 3.000, 'kg', 12.00, 2.00, [1]],
			['20', 'Bouquet', 0, 'pcs', 5.00, 0.26, [1]],
		], ['total' => 121.03, 'tva' => 7.70, 'especes' => 121.03] + self::HEADER, files: 1);

		$this->associate($eDocument, ['Carotte Conservation' => $eProductCarrot, 'Carotte Botte' => $eProductCarrot]);

		$eSale = ImportLib::import($eDocument, $this->getInput(payments: [\payment\MethodLib::CASH => 121.03]));

		$cItem = \selling\Item::model()
			->select(['product', 'name', 'number', 'price', 'vatRate'])
			->whereSale($eSale)
			->sort(['id' => SORT_ASC])
			->getCollection();

		$this->assertEquals([$eProductCarrot['id'], $eProductCarrot['id']], $cItem->find(fn($eItem) => $eItem['product']->notEmpty())->getColumnCollection('product')->getIds());
		$this->assertEquals([104.03, 12.00, 5.00], $cItem->getColumn('price'));
		$this->assertEquals([5.5, 20.0, 5.5], $cItem->getColumn('vatRate'), 'chaque ligne garde son taux');
		$this->assertEquals(['Bouquet', 1.0], [$cItem->last()['name'], $cItem->last()['number']], 'une ligne libre sans quantité compte une unité (CL-09)');
		$this->assertEquals(7.70, \selling\SaleLib::getById($eSale['id'])['vat']);

	}

	/**
	 * Un ticket importé se consulte depuis sa vente : la vente qu'il a faite, et le produit choisi pour
	 * chaque ligne, même désactivé depuis, sans aucun geste. La préparation est celle de la page.
	 */
	public function testImportedReadOnly(): void {

		$this->setClock(self::NOW);

		$eProductCarrot = $this->createProduct('Carotte');

		$eDocument = $this->createDocument([
			['14', 'Carotte Conservation', 29.705, 'kg', 104.03, 5.44, [1]],
			['20', 'Bouquet', 0, 'pcs', 5.00, 0.26, [1]],
		], ['total' => 109.03, 'tva' => 5.70, 'especes' => 109.03] + self::HEADER, files: 1);

		$this->associate($eDocument, ['Carotte Conservation' => $eProductCarrot]);

		$eSale = ImportLib::import($eDocument, $this->getInput(payments: [\payment\MethodLib::CASH => 109.03]));

		$eProductCarrot = \product\ProductLib::getById($eProductCarrot['id']);
		$eProductCarrot['status'] = \product\Product::INACTIVE;
		\product\ProductLib::update($eProductCarrot, ['status']);

		$eDocument = $this->getDocument($eDocument);
		$eDocument['cFile'] = FileLib::getByDocument($eDocument);
		$eDocument['sale'] = \selling\SaleLib::getById($eDocument['sale']);
		$eDocument['cLine'] = LineLib::getByDocument($eDocument);
		$eDocument['cDocumentDeducted'] = DocumentLib::getDeducted($eDocument);

		$html = new DocumentUi()->display($eDocument);

		$this->assertTrue(str_contains($html, \selling\SaleUi::url($eSale)), 'le ticket mène à sa vente');
		$this->assertEquals($eProductCarrot['id'], $eDocument['cLine']->first()['eProductDisabled']['id'], 'le produit désactivé depuis reste porté par sa ligne');
		$this->assertTrue($eDocument['cLine']->last()['free'], 'la ligne libre le reste');
		$this->assertFalse(str_contains($html, 'data-ajax'), 'aucun geste');
		$this->assertTrue($eDocument->acceptFiles(), 'ses photos se consultent jusqu\'au ménage');

	}

	/**
	 * La vente d'un client professionnel n'est pas sécurisée : remise en brouillon, elle se supprime, et
	 * le ticket reste importé. Sa consultation ne mène à aucune vente.
	 */
	public function testImportedSaleDeleted(): void {

		$this->setClock(self::NOW);

		$eDocument = $this->createDocument(eCustomer: $this->createCustomer(\selling\Customer::PRO, NULL));
		$eSale = ImportLib::import($eDocument, ['deliveredAt' => '2026-10-03', 'method' => [], 'amountIncludingVat' => []]);

		\selling\SaleLib::updatePreparationStatusCollection(new \Collection([\selling\SaleLib::getById($eSale['id'])]), \selling\Sale::DRAFT);
		\selling\SaleLib::delete(\selling\SaleLib::getById($eSale['id']));

		$this->assertTrue(\selling\SaleLib::getById($eSale['id'])->empty(), 'la vente du professionnel est supprimée');

		$eDocument = $this->getDocument($eDocument);
		$eDocument['cFile'] = FileLib::getByDocument($eDocument);
		$eDocument['sale'] = \selling\SaleLib::getById($eDocument['sale']);
		$eDocument['cLine'] = LineLib::getByDocument($eDocument);
		$eDocument['cDocumentDeducted'] = DocumentLib::getDeducted($eDocument);

		$html = new DocumentUi()->display($eDocument);

		$this->assertEquals(Document::IMPORTED, $eDocument['status'], 'le ticket reste importé');
		$this->assertFalse(str_contains($html, \selling\SaleUi::url($eSale)), 'aucun lien vers la vente supprimée');

	}

	/**
	 * « Déjà associées » dit combien de lignes le sont comme au ticket précédent : celles qui portent
	 * encore le choix que l'import précédent a retenu, produit ou « sans produit ».
	 */
	public function testKeptAsPreviousDocument(): void {

		$this->setClock(self::NOW);

		$articles = [
			['14', 'Carotte Conservation', 29.705, 'kg', 104.03, 5.44, [1]],
			['20', 'Bouquet', 0, 'pcs', 5.00, 0.26, [1]],
		];
		$header = ['total' => 109.03, 'tva' => 5.70, 'especes' => 109.03] + self::HEADER;

		$eProductCarrot = $this->createProduct('Carotte');

		$eDocument = $this->createDocument($articles, $header, files: 1);
		$this->associate($eDocument, ['Carotte Conservation' => $eProductCarrot]);

		$this->assertEquals(0, $this->countKept($eDocument), 'aucun import encore, rien n\'est repris');

		ImportLib::import($eDocument, $this->getInput(payments: [\payment\MethodLib::CASH => 109.03]));

		$eDocumentNext = $this->createDocument($articles, ['rapport' => '20261003002'] + $header, files: 1, settled: FALSE);

		$this->assertEquals(2, $this->countKept($eDocumentNext), 'le produit et le « sans produit » sont repris');

		$this->associate($eDocumentNext, ['Carotte Conservation' => $this->createProduct('Carotte nouvelle')]);

		$this->assertEquals(1, $this->countKept($eDocumentNext), 'une ligne associée autrement sur ce ticket est comptée');

	}

	private function countKept(Document $eDocument): int {

		$eDocument = $this->getDocument($eDocument);
		$cLine = LineLib::getByDocument($eDocument);

		LineLib::fillStates($cLine, DocumentLib::getControl($eDocument, $cLine, $this->eStructure), []);

		return MappingLib::countKept($cLine);

	}

	/**
	 * La remise permanente du client ne s'applique pas : le ticket porte ce qui a été encaissé.
	 */
	public function testImportCustomerDiscountIgnored(): void {

		$this->setClock(self::NOW);

		$eCustomer = $this->createCustomer(\selling\Customer::PRIVATE, \selling\Customer::COLLECTIVE, discount: 10);

		$eSale = ImportLib::import($this->createDocument(eCustomer: $eCustomer), $this->getInput());

		$eSale = \selling\SaleLib::getById($eSale['id']);

		$this->assertEquals(0, $eSale['discountPercent']);
		$this->assertEquals([1581.00, 82.40], [$eSale['priceIncludingVat'], $eSale['vat']]);

	}

	/**
	 * Une remise posée sur la vente après l'import ne touche pas ce que le ticket a encaissé (décidé le
	 * 2026-11-10) : aucun article du ticket n'est remisable.
	 */
	public function testImportItemsNotDiscountable(): void {

		$this->setClock(self::NOW);

		$eCustomer = $this->createCustomer(\selling\Customer::PRIVATE, \selling\Customer::COLLECTIVE, discount: 10);

		$eSale = ImportLib::import($this->createDocument(eCustomer: $eCustomer), $this->getInput());

		$discountable = \selling\Item::model()
			->whereSale($eSale)
			->getColumn('discountable');

		$this->assertTrue($discountable !== [], 'la vente porte les articles du ticket');
		$this->assertEquals([FALSE], array_values(array_unique($discountable)), 'aucun article du ticket ne recevra une remise posée ensuite');

	}

	/**
	 * La vente importée suit les règles d'une vente livrée (décidé le 11/10/2026) : elle revient en
	 * confirmation, s'annule, change de client et se copie comme elle. Seuls les documents restent
	 * refusés, la vente venant d'un document déjà émis ailleurs (R-35). Le client est un professionnel,
	 * dont la vente n'est pas sécurisée : chaque geste se compare à la même vente lue sans sa marque.
	 */
	public function testImportedSaleDelivered(): void {

		$this->setClock(self::NOW);

		$eCustomerPro = $this->createCustomer(\selling\Customer::PRO, NULL);

		$eDocument = $this->createDocument(eCustomer: $eCustomerPro);

		$eSale = ImportLib::import($eDocument, $this->getInput());

		$eSale = \selling\SaleLib::getById($eSale['id']);
		$eSale['cPayment'] = \payment\PaymentTransactionLib::getAll($eSale);

		$this->assertFalse($eSale['secured'], 'la vente d\'un professionnel n\'est pas sécurisée');
		$this->assertEquals(\selling\Sale::EXCLUDING, $eSale['taxes']);
		$this->assertEquals([1581.00, 1498.60, 82.40], [$eSale['priceIncludingVat'], $eSale['priceExcludingVat'], $eSale['vat']], 'la vente hors taxes d\'un professionnel porte le total et la TVA du ticket');

		$eSaleUnmarked = clone $eSale;
		$eSaleUnmarked['imported'] = FALSE;

		foreach([
			'acceptUpdatePreparationStatus' => 'changement de statut',
			'acceptStatusConfirmed' => 'confirmation',
			'acceptStatusCanceled' => 'annulation',
			'acceptUpdateCustomer' => 'changement de client',
			'acceptDuplicate' => 'copie',
		] as $accept => $gesture) {
			$this->assertTrue($eSale->$accept(), $gesture.' d\'une vente importée');
			$this->assertTrue($eSaleUnmarked->$accept(), $gesture.' d\'une vente livrée ordinaire');
		}

		foreach([
			'acceptInvoice' => 'facturation',
			// Pas de bon de livraison : la vente vient d'un document déjà émis ailleurs (R-35, arbitré le 07/10/2026)
			'acceptDeliveryNote' => 'bon de livraison',
		] as $accept => $gesture) {
			$this->assertFalse($eSale->$accept(), $gesture.' d\'une vente importée');
			$this->assertTrue($eSaleUnmarked->$accept(), $gesture.' d\'une vente livrée ordinaire, le refus ne tient pas à la marque');
		}

		// Ni bon de commande : sans aucun document, la ligne « Documents » de la vente disparaît. Le bon de
		// commande d'une vente ordinaire n'existe que tant qu'elle n'est pas payée, d'où le témoin non payé.
		$eSaleUnmarkedUnpaid = clone $eSaleUnmarked;
		$eSaleUnmarkedUnpaid['paymentStatus'] = \selling\Sale::NOT_PAID;

		$eSaleUnpaid = clone $eSale;
		$eSaleUnpaid['paymentStatus'] = \selling\Sale::NOT_PAID;

		$this->assertFalse($eSaleUnpaid->acceptOrderForm(), 'bon de commande d\'une vente importée à régler');
		$this->assertTrue($eSaleUnmarkedUnpaid->acceptOrderForm(), 'bon de commande d\'une vente ordinaire à régler, le refus ne tient pas à la marque');

		// Le règlement passe par le panneau des ventes sans bridage (R-54, planche 4, X, décidé le 06/10/2026)
		$this->assertTrue($eSale->acceptUpdatePayment(), 'les règlements d\'une vente importée se changent');

		// La suppression est refusée à toute vente livrée et payée, importée ou non
		$this->assertFalse($eSale->acceptDelete(), 'suppression');
		$this->assertTrue($eSale->acceptCreditNote(), 'avoir');

		// Les articles d'une vente livrée ne se modifient pas, et se modifient de nouveau une fois la
		// vente revenue en confirmation
		$items = function(\selling\Sale $eSale): array {

			$cItem = \selling\Item::model()
				->select(['id', 'structure', 'product' => ['profile'], 'sale' => \selling\Sale::getSelection()])
				->whereSale($eSale)
				->getCollection();

			return array_values(array_unique($cItem->makeArray(fn(\selling\Item $eItem) => $eItem->acceptWrite())));

		};

		$this->assertEquals([FALSE], $items($eSale), 'articles d\'une vente importée livrée');

		\selling\SaleLib::updatePreparationStatusCollection(new \Collection([$eSale]), \selling\Sale::CONFIRMED);

		$this->assertEquals(\selling\Sale::CONFIRMED, \selling\SaleLib::getById($eSale['id'])['preparationStatus'], 'la vente importée revient en confirmation');
		$this->assertEquals([TRUE], $items($eSale), 'articles d\'une vente importée revenue en confirmation');

		// Un avoir n'est pas une vente importée : il ne reprend pas la marque, et la colonne prend son
		// défaut, FALSE, à sa création
		$this->assertFalse(\selling\SaleLib::buildCreditNote($eSale, ['deliveredAt' => '2026-10-03'])->offsetExists('imported'), 'avoir');

	}

	/**
	 * Les mêmes gestes par l'API, qui passe par les mêmes gardes que le web : la facture est refusée,
	 * les règlements se changent.
	 */
	public function testImportedSaleDeliveredApi(): void {

		$this->setClock(self::NOW);

		$eSale = ImportLib::import($this->createDocument(eCustomer: $this->createCustomer(\selling\Customer::PRO, NULL)), $this->getInput());

		$response = $this->callApi('PATCH', 'sale/{id}/payments', body: [
			'payments' => [
				['method' => \payment\MethodLib::getByFqn($this->eStructure, \payment\MethodLib::CASH)['id'], 'status' => \payment\Payment::PAID, 'amountIncludingVat' => 1581.00, 'paidAt' => '2026-10-03'],
			],
		], get: ['id' => $eSale['id']]);

		$this->assertEquals(200, $response['status'], 'les règlements se changent aussi par l\'API (R-54)');

		// Décor : un client facturable, SIRET et adresse posés par `CustomerLib::update()` sans `build()`,
		// pour que la facture ne soit refusée que par la marque de la vente
		$eCustomer = \selling\CustomerLib::getById($eSale['customer']['id']);
		$eCustomer->merge([
			'siret' => '00000001800010',
			'invoiceStreet1' => '1 rue des Essais',
			'invoicePostcode' => '43000',
			'invoiceCity' => 'Le Puy-en-Velay',
		]);
		\selling\CustomerLib::update($eCustomer, ['siret', 'invoiceStreet1', 'invoicePostcode', 'invoiceCity']);

		$invoice = fn() => $this->callApi('POST', 'invoice', body: [
			'customer' => $eCustomer['id'],
			'sales' => [$eSale['id']],
			'date' => '2026-10-05',
			'dueDate' => '2026-11-04',
			'paymentCondition' => NULL,
			'header' => NULL,
			'footer' => NULL,
			'customerElectronicAddress' => NULL,
			'structureElectronicAddress' => NULL,
			'status' => \selling\Invoice::DRAFT
		]);

		$response = $invoice();

		$this->assertEquals(400, $response['status'], 'une vente importée ne se facture pas par l\'API (R-35)');
		$this->assertEquals(['Invoice::sales.accepted'], array_column($response['body'], 'code'), 'refusée par ses ventes, rien d\'autre');
		$this->assertEquals(0, \selling\Invoice::model()->whereCustomer($eCustomer)->count(), 'aucune facture créée');

		// Décor : la marque retirée par `SaleLib::update()` sans `build()`, que seul l'import pose
		$eSaleUnmarked = \selling\SaleLib::getById($eSale['id']);
		$eSaleUnmarked['imported'] = FALSE;
		\selling\SaleLib::update($eSaleUnmarked, ['imported']);

		$this->assertEquals(201, $invoice()['status'], 'la même vente sans la marque se facture, le refus tient à la marque');

		$this->assertEquals(\selling\Sale::DELIVERED, \selling\SaleLib::getById($eSale['id'])['preparationStatus'], 'la vente est restée livrée');

	}

	/**
	 * Une vente importée revient en confirmation et change de client par l'API, comme une vente livrée.
	 */
	public function testImportedSaleStatusApi(): void {

		$this->setClock(self::NOW);

		$eSale = ImportLib::import($this->createDocument(eCustomer: $this->createCustomer(\selling\Customer::PRO, NULL)), $this->getInput());

		$response = $this->callApi('PATCH', 'sale/{id}/customer', body: ['customer' => $this->getCustomer()['id']], get: ['id' => $eSale['id']]);

		$this->assertEquals(200, $response['status'], 'client');
		$this->assertEquals($this->getCustomer()['id'], \selling\SaleLib::getById($eSale['id'])['customer']['id']);

		$response = $this->callApi('PATCH', 'sale/{id}/confirm', get: ['id' => $eSale['id']]);

		$this->assertEquals(200, $response['status'], 'confirmation');
		$this->assertEquals(\selling\Sale::CONFIRMED, \selling\SaleLib::getById($eSale['id'])['preparationStatus']);

	}

	/**
	 * Une vente importée ne se facture pas, quel que soit le document (R-35) : ni seule, ni dans une
	 * facturation groupée par client ou par mois. Chaque requête est éprouvée sur la vente marquée, puis
	 * sur la même vente démarquée, pour que le refus tienne à la marque et non à un autre filtre.
	 */
	public function testImportedSaleNotInvoiced(): void {

		$this->setClock(self::NOW);

		$eCustomer = $this->createCustomer(\selling\Customer::PRO, NULL);

		$eSale = ImportLib::import($this->createDocument(eCustomer: $eCustomer), $this->getInput());
		$eSale = \selling\SaleLib::getById($eSale['id']);

		// Décor : la facturation mensuelle ne retient que les ventes non réglées. `SaleLib::update()` sans
		// `build()`, aucun formulaire ne posant un statut de règlement sans règlement ; seul le filtre
		// `imported` est éprouvé ici
		$eSale['paymentStatus'] = \selling\Sale::NOT_PAID;
		\selling\SaleLib::update($eSale, ['paymentStatus']);

		$invoiceable = fn() => [
			'seule' => \selling\SaleLib::getAcceptedForInvoice($eCustomer, [$eSale['id']])->count(),
			'par client' => \selling\SaleLib::getForInvoiceByCustomer($eCustomer, new \Collection(), 365)->count(),
			'par mois' => \selling\SaleLib::getForInvoiceBySales($this->eStructure, [$eSale['id']])->count(),
		];

		$this->assertEquals(['seule' => 0, 'par client' => 0, 'par mois' => 0], $invoiceable(), 'une vente importée');

		// Décor : la marque retirée par `SaleLib::update()` sans `build()`, que seul l'import pose
		$eSale['imported'] = FALSE;
		\selling\SaleLib::update($eSale, ['imported']);

		$this->assertEquals(['seule' => 1, 'par client' => 1, 'par mois' => 1], $invoiceable(), 'la même vente sans la marque');

	}

	public function testImportTwice(): void {

		$this->setClock(self::NOW);

		$eDocument = $this->createDocument();

		ImportLib::import($eDocument, $this->getInput());

		$fw = $this->import($this->getDocument($eDocument), $this->getInput());

		$this->assertTrue($fw->has('Document::status'), (string)$fw);

		$fw = $this->import($this->createDocument(), $this->getInput());

		$this->assertTrue($fw->has('Document::duplicate'), 'le même rapport de la même balance : '.$fw);

	}

	/**
	 * Deux imports simultanés du même ticket : le second a lu le ticket encore lu avant que le premier ne
	 * l'importe, passe donc les préconditions, et c'est la relecture sous verrou qui doit le refuser.
	 */
	public function testImportStale(): void {

		$this->setClock(self::NOW);

		$eDocument = $this->createDocument();
		$eDocumentStale = clone $eDocument;

		ImportLib::import($eDocument, $this->getInput());

		$sales = \selling\Sale::model()->whereStructure($this->eStructure)->count();

		$this->assertEquals(Document::READ, $eDocumentStale['status']);

		$fw = $this->import($eDocumentStale, $this->getInput('2026-10-02'));

		$this->assertTrue($fw->has('Document::status'), 'le ticket importé entre-temps : '.$fw);
		$this->assertEquals($sales, \selling\Sale::model()->whereStructure($this->eStructure)->count(), 'aucune vente de plus');

	}

	/**
	 * Sans numéro de rapport, un ticket du même client, à la même date de vente et au même total qu'un
	 * ticket importé est un doublon probable, importable après confirmation (R-12, r4).
	 */
	public function testDuplicateProbable(): void {

		$this->setClock(self::NOW);

		$header = ['rapport' => NULL] + self::HEADER;

		$eDocument = $this->createDocument(header: $header);

		$this->assertEquals(NULL, $eDocument['date']);

		ImportLib::import($eDocument, $this->getInput());

		$eDocumentOther = $this->createDocument(header: $header);

		$fw = $this->import($eDocumentOther, $this->getInput());

		$this->assertTrue($fw->has('Document::duplicateProbable'), 'même client, même date et même total, sans numéro de rapport : '.$fw);

		$fw = $this->import($this->createDocument(header: $header, eCustomer: $this->createCustomer(\selling\Customer::PRIVATE, \selling\Customer::COLLECTIVE)), $this->getInput());

		$this->assertTrue($fw->ok(), 'un autre client n\'est pas un doublon : '.$fw);

		$fw = $this->import($eDocumentOther, $this->getInput('2026-10-02'));

		$this->assertTrue($fw->ok(), 'un autre jour n\'est pas un doublon : '.$fw);

		$fw = $this->import($this->createDocument(header: $header), ['duplicate' => '1'] + $this->getInput());

		$this->assertTrue($fw->ok(), 'le doublon probable confirmé s\'importe : '.$fw);

	}

	/**
	 * Une facture se reconnaît à son numéro, un ticket de caisse à son numéro et à sa date (R-50) : le
	 * même numéro est un doublon certain, sans confirmation possible.
	 */
	public function testDuplicateByNumber(): void {

		$this->setClock(self::NOW);

		$eDocument = $this->createTyped(Document::INVOICE, 'F-2026-10', '2026-10-01');

		ImportLib::import($eDocument, ['paid' => '1'] + $this->getInput());

		$fw = $this->import($this->createTyped(Document::INVOICE, 'F-2026-10', '2026-10-02'), ['duplicate' => '1', 'paid' => '1'] + $this->getInput());

		$this->assertTrue($fw->has('Document::duplicate'), 'le même numéro de facture, même confirmé : '.$fw);

		$fw = $this->import($this->createTyped(Document::RECEIPT, 'F-2026-10', '2026-10-01'), $this->getInput());

		$this->assertFalse($fw->has('Document::duplicate'), 'un ticket de caisse ne se compare pas aux factures : '.$fw);

		$eDocument = $this->createTyped(Document::RECEIPT, '42', '2026-10-01');

		ImportLib::import($eDocument, $this->getInput('2026-10-02'));

		$fw = $this->import($this->createTyped(Document::RECEIPT, '42', '2026-10-01'), $this->getInput('2026-10-03'));

		$this->assertTrue($fw->has('Document::duplicate'), 'le même ticket de caisse du même jour : '.$fw);

		$fw = $this->import($this->createTyped(Document::RECEIPT, '42', '2026-09-30'), $this->getInput('2026-09-30'));

		$this->assertFalse($fw->has('Document::duplicate'), 'le même numéro de ticket un autre jour : '.$fw);

	}

	/**
	 * Un ticket dont la vente a été annulée ne compte plus nulle part : sa copie n'est pas un doublon, et
	 * s'importe.
	 */
	public function testDuplicateSaleCanceled(): void {

		$this->setClock(self::NOW);

		$eDocument = $this->createDocument();
		$eSale = ImportLib::import($eDocument, $this->getInput());

		\selling\SaleLib::updatePreparationStatusCollection(new \Collection([\selling\SaleLib::getById($eSale['id'])]), \selling\Sale::CANCELED);

		$eDocumentCopy = $this->createDocument();

		$this->assertTrue(DocumentLib::getDuplicate($eDocumentCopy)->empty(), 'la vente annulée ne retient plus sa copie');

		$fw = $this->import($eDocumentCopy, $this->getInput());

		$this->assertTrue($fw->ok(), (string)$fw);

	}

	/**
	 * Le client ne se demande plus au dépôt (R-47) : un document sans client attend qu'il soit choisi, et
	 * l'import le dit.
	 */
	public function testImportWithoutCustomer(): void {

		$this->setClock(self::NOW);

		$eDocument = $this->createDocument();
		$eDocument['customer'] = new \selling\Customer();

		DocumentLib::update($eDocument, ['customer']);

		$fw = $this->import($this->getDocument($eDocument), $this->getInput());

		$this->assertTrue($fw->has('Document::customer.check'), (string)$fw);
		$this->assertFalse($fw->has('Document::customer'), 'le refus d\'un client supprimé ne vaut pas pour un client à choisir');

	}

	/**
	 * Un ticket sans aucun règlement s'importe en vente « non payée », que ses règlements complètent
	 * ensuite comme ceux de toute vente. Un partage commencé doit faire le total.
	 */
	public function testImportWithoutPayment(): void {

		$this->setClock(self::NOW);

		$eDocument = $this->createDocument();

		$eSale = ImportLib::import($eDocument, ['deliveredAt' => '2026-10-03', 'method' => [], 'amountIncludingVat' => []]);
		$eSale = \selling\SaleLib::getById($eSale['id']);

		$this->assertEquals(\selling\Sale::NOT_PAID, $eSale['paymentStatus'], 'un ticket importé sans règlement');
		$this->assertEquals(0, \payment\Payment::model()->whereSale($eSale)->whereStatus(\payment\Payment::PAID)->count(), 'aucun règlement payé');
		$this->assertEquals(\selling\Sale::DELIVERED, $eSale['preparationStatus']);

		$eSale['cPayment'] = \payment\PaymentTransactionLib::getAll($eSale);
		$this->assertTrue($eSale->acceptUpdatePayment(), 'les règlements de la vente importée ne se renseignent pas ensuite');

	}

	public function testRefusedBeforeWriting(): void {

		$this->setClock(self::NOW);

		$eDocument = $this->createDocument();

		$fw = $this->import($eDocument, $this->getInput('2026-10-06'));
		$this->assertTrue($fw->has('Document::date.future'), (string)$fw);

		$fw = $this->import($eDocument, $this->getInput(payments: [\payment\MethodLib::CASH => 1580.00]));
		$this->assertTrue($fw->has('Document::payments'), 'un partage qui ne fait pas le total : '.$fw);

		$fw = $this->import($eDocument, ['deliveredAt' => '2026-10-03', 'method' => [999999999], 'amountIncludingVat' => [1581.00]]);
		$this->assertTrue($fw->has('Document::payments'), 'un moyen d\'une autre structure : '.$fw);

		$fw = $this->import($eDocument, $this->getInput(payments: [\payment\MethodLib::ONLINE_CARD => 1581.00]));
		$this->assertTrue($fw->has('Document::payments'), 'la carte en ligne, que seul l\'encaissement Stripe pose : '.$fw);

		$this->associate($eDocument, ['Carotte Conservation' => $this->createProduct('Carotte', 'bunch')]);

		$fw = $this->import($eDocument, $this->getInput());
		$this->assertTrue($fw->has('Document::unit'), 'une ligne au poids sur un produit en bottes : '.$fw);

		$this->associate($eDocument, ['Carotte Conservation' => $this->createProduct('Carotte')]);

		$this->assertEquals(0, \selling\Sale::model()->whereStructure($this->eStructure)->whereCustomer($this->getCustomer())->count(), 'un refus n\'a rien écrit');

		$fw = $this->import($eDocument, $this->getInput());
		$this->assertTrue($fw->ok(), 'le ticket corrigé s\'importe : '.$fw);

	}

	/**
	 * Le client choisi au dépôt, désactivé ou fusionné avant l'import, ne reçoit pas la vente : le refus
	 * nomme le client, pas un champ de vente absent de l'écran.
	 */
	public function testCustomerGone(): void {

		$this->setClock(self::NOW);

		$eDocument = $this->createDocument();

		$eCustomer = $this->getCustomer();
		$eCustomer['status'] = \selling\Customer::INACTIVE;
		\selling\CustomerLib::update($eCustomer, ['status']);

		$fw = $this->import($eDocument, $this->getInput());

		$this->assertTrue($fw->has('Document::customer'), 'client désactivé : '.$fw);
		$this->assertFalse($fw->has('Sale::customer.check'), 'le refus parle du champ de la vente');

		$eCustomer['status'] = \selling\Customer::ACTIVE;
		\selling\CustomerLib::update($eCustomer, ['status']);

		$fw = $this->import($eDocument, $this->getInput(payments: [\payment\MethodLib::CASH => 1580.00]));

		$this->assertFalse($fw->has('Document::customer'), 'client réactivé : '.$fw);

		$eCustomerKept = $this->createCustomer(\selling\Customer::PRIVATE, \selling\Customer::COLLECTIVE);

		\selling\CustomerMergeLib::merge($eCustomerKept, \selling\CustomerLib::getById($eCustomer['id']));

		$fw = $this->import($eDocument, $this->getInput());

		$this->assertTrue($fw->has('Document::customer'), 'client fusionné : '.$fw);

	}

	/**
	 * Un client exonéré de TVA (intracommunautaire ou hors UE) ne reçoit pas un ticket qui a encaissé de la
	 * TVA (R-24b) : la vente l'effacerait. Sans TVA sur le ticket, il n'y a rien à effacer.
	 */
	public function testCustomerVatExempt(): void {

		$this->setClock(self::NOW);

		foreach([\selling\Customer::INTRACOM, \selling\Customer::EXTRACOM] as $vatApplication) {

			$eCustomer = $this->createCustomer(\selling\Customer::PRO, NULL, vatApplication: $vatApplication);

			$fw = $this->import($this->createDocument(eCustomer: $eCustomer), $this->getInput());

			$this->assertTrue($fw->has('Document::customer.exempt'), $vatApplication.' : '.$fw);
			$this->assertEquals(0, \selling\Sale::model()->whereCustomer($eCustomer)->count(), $vatApplication.' : une vente a été écrite');

			$this->assertTrue(new Document()->acceptCustomerVat($eCustomer, 0.0), $vatApplication.' : un ticket sans TVA est refusé');

		}

		$this->assertTrue(new Document()->acceptCustomerVat($this->getCustomer(), 82.40), 'un client soumis à la TVA est refusé');

	}

	/**
	 * Le client d'un document se choisit parmi les clients actifs de la structure (R-47, R-48) : `build()`
	 * refuse un client d'une autre structure, et accepte qu'il n'y en ait pas encore, l'import l'attendant.
	 */
	public function testBuildCustomer(): void {

		// Le ticket du dépôt, que `doCreate` construit en lecture
		$eDocument = new Document(['status' => Document::READING]);

		$fw = new \FailWatch();

		$eDocument->build(['customer'], ['customer' => $this->getCustomer()['id']]);

		$this->assertTrue($fw->ok(), (string)$fw);
		$this->assertEquals($this->getCustomer()['id'], $eDocument['customer']['id']);

		$eCustomerOther = \selling\Customer::model()
			->select('id')
			->whereStructure('!=', $this->eStructure)
			->whereStatus(\selling\Customer::ACTIVE)
			->get();

		if($this->assertDecorPresent($eCustomerOther->notEmpty(), 'un client actif d\'une autre structure') === FALSE) {
			return;
		}

		$fw = new \FailWatch();

		new Document(['status' => Document::READ])->build(['customer'], ['customer' => $eCustomerOther['id']]);

		$this->assertTrue($fw->has('Document::customer.check'), 'autre structure : '.$fw);

		$fw = new \FailWatch();

		$eDocument = new Document(['status' => Document::READ]);
		$eDocument->build(['customer'], ['customer' => '']);

		$this->assertTrue($fw->ok(), 'sans client : '.$fw);
		$this->assertTrue($eDocument['customer']->empty());

	}

	/**
	 * Les espèces d'une vente importée rejoignent le cahier de caisse comme celles de toute vente (R-27) :
	 * le cahier des espèces propose le règlement, et ne propose pas celui de la carte.
	 */
	public function testImportCash(): void {

		$this->setClock(self::NOW);

		$eMethodCash = \payment\MethodLib::getByFqn($this->eStructure, \payment\MethodLib::CASH);

		$eRegister = new \cash\Register([
			'paymentMethod' => $eMethodCash,
			'hasAccounts' => FALSE,
			'accountNumber' => NULL,
			'bankAccountNumber' => NULL,
		]);

		\cash\RegisterLib::create($eRegister);

		\cash\CashLib::create(new \cash\Cash([
			'register' => $eRegister,
			'date' => '2026-10-01',
			'type' => \cash\Cash::CREDIT,
			'source' => \cash\Cash::INITIAL,
			'amountIncludingVat' => 0.0,
		]));

		$eRegister = \cash\RegisterLib::getById($eRegister['id']);

		// Ce que l'écran d'import annonce au cahier : les espèces du partage, et rien pour un autre moyen
		$cMethod = \payment\MethodLib::getForManualPayment($this->eStructure, $this->getCustomer());
		$eMethodCard = \payment\MethodLib::getByFqn($this->eStructure, \payment\MethodLib::CARD);

		$this->assertEquals(10.00, ImportLib::getCashRegistered($this->eStructure, $cMethod, [$eMethodCash['id'] => 10.00, $eMethodCard['id'] => 1571.00]), 'les espèces annoncées au cahier');
		$this->assertEquals(0.0, ImportLib::getCashRegistered($this->eStructure, $cMethod, [$eMethodCard['id'] => 1581.00]), 'un partage sans espèces annonce des espèces');

		$eSale = ImportLib::import($this->createDocument(), $this->getInput(payments: [\payment\MethodLib::CASH => 10.00, \payment\MethodLib::CARD => 1571.00]));

		$probe = new class extends \cash\SuggestionLib {
			public static function amounts(\cash\Register $eRegister, \selling\Sale $eSale): array {
				return self::getWaiting(\cash\Cash::SELL_SALE, NULL, eRegister: $eRegister)
					->where('m1.sale', $eSale['id'])
					->getCollection()
					->getColumn('amountIncludingVat');
			}
		};

		$this->assertEquals([10.00], $probe::amounts($eRegister, $eSale), 'le cahier des espèces propose les 10,00 € d\'espèces, et eux seuls');

	}

	public function testOpenLine(): void {

		$this->setClock(self::NOW);

		$eDocument = $this->createDocument(settled: FALSE);

		$cLine = LineLib::getByDocument($eDocument);
		$control = DocumentLib::getControl($eDocument, $cLine, $this->eStructure);

		$this->assertEquals($cLine->getKeys(), $control['open'], 'les lignes ni associées ni réglées « sans produit » ne sont pas toutes à associer');
		$this->assertFalse($control['ready'], 'une ligne à associer s\'importe en ligne libre (R-15b)');

		$fw = $this->import($eDocument, $this->getInput());

		$this->assertTrue($fw->has('Document::open'), (string)$fw);
		$this->assertFalse($fw->has('Document::controlAmount') or $fw->has('Document::controlVat'), 'une ligne à associer est dite fausse sur les totaux');

	}

	/**
	 * Une ligne suggérée ne retient pas l'import : elle compte comme associée au contrôle, et s'importe
	 * avec sa suggestion, que la ligne garde ensuite et que le ticket suivant retrouve (R-14).
	 */
	public function testSuggestedImported(): void {

		$this->setClock(self::NOW);

		$eProductFennel = $this->createProduct('Fenouil');

		$eDocument = $this->createDocument();

		$this->associate($eDocument, ['Fenouil' => new \product\Product()]);

		$cLine = LineLib::getByDocument($eDocument);
		$eLineFennel = $cLine->find(fn(Line $eLine) => $eLine['label'] === 'Fenouil')->first();

		$control = DocumentLib::getControl($eDocument, $cLine, $this->eStructure);

		if($this->assertDecorPresent(
			($control['suggestions'][$eLineFennel['position']] ?? new \product\Product())->is($eProductFennel),
			'la ligne Fenouil reçoit le produit Fenouil en suggestion'
		) === FALSE) {
			return;
		}

		$this->assertEquals([], $control['open'], 'une ligne suggérée reste à associer');
		$this->assertTrue($control['ready'], 'une ligne suggérée retient l\'import');

		$eSale = ImportLib::import($eDocument, $this->getInput());

		$this->assertTrue(LineLib::getByDocument($eDocument)[$eLineFennel['position']]['product']->is($eProductFennel), 'la ligne ne garde pas le produit importé');

		$cItem = \selling\Item::model()
			->select(['product'])
			->whereSale($eSale)
			->whereProduct($eProductFennel)
			->getCollection();

		$this->assertEquals(1, $cItem->count(), 'la vente ne porte pas le fenouil suggéré');

		$eDocumentNext = $this->createDocument(header: ['rapport' => '20261004001', 'tickets' => 12] + self::HEADER, settled: FALSE);

		$this->assertTrue(LineLib::getByDocument($eDocumentNext)[$eLineFennel['position']]['product']->is($eProductFennel), 'le ticket suivant ne retrouve pas le fenouil');

	}

	public function testProductDisabled(): void {

		$this->setClock(self::NOW);

		$eProductCarrot = $this->createProduct('Carotte');

		$eDocument = $this->createDocument();

		$this->associate($eDocument, ['Carotte Conservation' => $eProductCarrot]);

		$eProductCarrot = \product\ProductLib::getById($eProductCarrot['id']);
		$eProductCarrot['status'] = \product\Product::INACTIVE;
		\product\ProductLib::update($eProductCarrot, ['status']);

		$eLine = LineLib::getByDocument($eDocument)->find(fn(Line $eLine) => $eLine['label'] === 'Carotte Conservation')->first();

		$this->assertTrue($eLine['product']->empty(), 'une ligne associée à un produit désactivé ne revient pas à associer (R-13, CL-34)');
		$this->assertTrue($eLine['eProductDisabled']->is($eProductCarrot), 'le produit désactivé n\'est pas nommé sur la ligne');
		$this->assertFalse(
			(MappingLib::getSuggestions($this->eStructure, LineLib::getByDocument($eDocument))[$eLine['position']] ?? new \product\Product())->is($eProductCarrot),
			'le produit désactivé est proposé'
		);

		$eProductCarrot['status'] = \product\Product::ACTIVE;
		\product\ProductLib::update($eProductCarrot, ['status']);

		$eLine = LineLib::getByDocument($eDocument)[$eLine['position']];

		$this->assertTrue($eLine['product']->is($eProductCarrot), 'le produit réactivé ne reprend pas la ligne');
		$this->assertTrue($eLine['eProductDisabled']->empty());

	}

	public function testSuggestions(): void {

		$this->setClock(self::NOW);

		$eProductCarrot = $this->createProduct('Carotte');
		$eProductCauliflower = $this->createProduct('Chou-fleur');
		$this->createProduct('Chou');
		$this->createProduct('Radis', 'kg');
		$eProductRadishBunch = $this->createProduct('Radis', 'bunch');
		$eProductSalad = $this->createProduct('Salade', NULL);

		$eDocument = $this->createDocument(settled: FALSE);

		$cLine = LineLib::getByDocument($eDocument);

		$suggestions = MappingLib::getSuggestions($this->eStructure, $cLine);

		$labels = [];

		foreach($cLine as $eLine) {
			if(array_key_exists($eLine['position'], $suggestions)) {
				$labels[$eLine['label']] = $suggestions[$eLine['position']]['id'];
			}
		}

		$this->assertEquals($eProductCarrot['id'], $labels['Carotte Conservation'] ?? NULL);
		$this->assertEquals($eProductCauliflower['id'], $labels['Chou Fleur'] ?? NULL, 'le nom le plus complet l\'emporte sur « Chou »');
		$this->assertEquals($eProductRadishBunch['id'], $labels['Radis Botte'] ?? NULL, 'une ligne en pièces ne reçoit pas le radis au kilo (R-16)');
		$this->assertEquals($eProductSalad['id'], $labels['Salade Piece'] ?? NULL, 'un produit sans unité va à une ligne en pièces');
		$this->assertTrue(($labels['Chou Rave'] ?? NULL) !== $eProductCauliflower['id'], 'Chou Rave ne reçoit pas le chou-fleur');

	}

	public function testAbandon(): void {

		$this->setClock(self::NOW);

		$eDocument = $this->createDocument();

		DocumentLib::abandon($eDocument);

		$this->assertEquals(Document::ABANDONED, $this->getDocument($eDocument)['status']);
		$this->assertEquals(3, FileLib::getByDocument($eDocument)->count(), 'les photos restent à l\'abandon, R-04 étant amendée le 06/10/2026');
		$this->assertEquals(0, LineLib::getByDocument($eDocument)->count());

		$fw = $this->import($this->getDocument($eDocument), $this->getInput());

		$this->assertTrue($fw->has('Document::status'), (string)$fw);

	}

	/**
	 * Un document refusé après la lecture attend au-dessus des ventes jusqu'à ce qu'on l'abandonne.
	 */
	public function testAbandonRefused(): void {

		$this->setClock(self::NOW);

		$eDocument = $this->createDocument();
		$eDocument->merge([
			'status' => Document::REFUSED,
			'refusal' => Document::PURCHASE,
		]);

		DocumentLib::update($eDocument, ['status', 'refusal']);

		$cDocumentWaiting = DocumentLib::getWaiting($this->eStructure);

		$this->assertTrue($cDocumentWaiting->find(fn(Document $e) => $e->is($eDocument))->notEmpty(), 'un document refusé attend au-dessus des ventes');

		DocumentLib::abandon($this->getDocument($eDocument));

		$this->assertEquals(Document::ABANDONED, $this->getDocument($eDocument)['status']);

	}

	public function testAbandonAfterImport(): void {

		$this->setClock(self::NOW);

		$eDocument = $this->createDocument();

		// Le ticket tel que l'écran l'a lu avant qu'un autre import ne passe
		$eDocumentRead = $this->getDocument($eDocument);

		$fw = $this->import($eDocument, $this->getInput());
		$this->assertTrue($fw->ok(), (string)$fw);

		try {
			DocumentLib::abandon($eDocumentRead);
			$this->assertFail('un ticket importé entre la lecture et l\'abandon a été abandonné');
		} catch(\UnsupportedException) {
		}

		$this->assertEquals(Document::IMPORTED, $this->getDocument($eDocument)['status'], 'un ticket importé a été défait par un abandon (R-12)');
		$this->assertTrue(Document::model()->inTransaction(), 'le refus d\'abandon a fermé la transaction de l\'appelant');

	}

	public function testAbandonWhileReading(): void {

		$this->setClock(self::NOW);

		$eDocument = new Document(['customer' => $this->getCustomer()]);

		DocumentLib::create($eDocument, new \Collection([FileLib::build(base64_decode(self::PNG), 0)]));

		// Le ticket est abandonné pendant que le modèle le lit : la lecture finit, mais ne doit plus rien écrire (R-34)
		$this->read($eDocument, function() use($eDocument) {

			DocumentLib::abandon($this->getDocument($eDocument));

			return self::HEADER + [
				'articles' => [
					['numero' => '14', 'libelle' => 'Carotte Conservation', 'quantite' => 29.705, 'unite' => 'kg', 'pieces' => NULL, 'passages' => NULL, 'montant' => 104.03, 'montant_ht' => NULL, 'tva' => 5.44, 'taux' => NULL, 'conditionnement' => NULL, 'contenu' => NULL, 'photo' => 1],
				],
			];

		});

		$this->assertEquals(Document::ABANDONED, $this->getDocument($eDocument)['status'], 'un ticket abandonné pendant sa lecture revient lu');
		$this->assertEquals(0, LineLib::getByDocument($eDocument)->count(), 'un ticket abandonné pendant sa lecture reçoit ses lignes');

	}

	public function testReadOutOfRange(): void {

		$this->setClock(self::NOW);

		[, $quantityMax] = Line::model()->getPropertyRange('quantity');
		[, $amountMax] = Line::model()->getPropertyRange('amountIncludingVat');
		[, $ticketsMax] = Document::model()->getPropertyRange('tickets');

		$eDocument = $this->createDocument([
			['14', 'Carotte Conservation', 29.705, 'kg', 104.03, 5.44, [1]],
			['15', 'Carotte Botte', $quantityMax + 1, 'kg', 12.00, 0.63, [1]],
			['16', 'Courge', 3.000, 'kg', $amountMax + 1, 0.63, [1]],
			['17', 'Céleri', 3.000, 'kg', 12.00, $amountMax + 1, [1]],
		], ['total' => $amountMax + 1, 'tickets' => $ticketsMax + 1] + self::HEADER, files: 1);

		$this->assertEquals(Document::READ, $eDocument['status'], 'une valeur hors des colonnes bloque la lecture');
		$this->assertEquals(['Carotte Conservation'], LineLib::getByDocument($eDocument)->getColumn('label'), 'une ligne hors des colonnes est reprise');
		$this->assertEquals(NULL, $eDocument['amountIncludingVat'], 'un total hors de la colonne est repris');
		$this->assertEquals(NULL, $eDocument['tickets'], 'un nombre de tickets hors de la colonne est repris');

	}

	public function testDeliveredAtUnreadable(): void {

		$this->setClock(self::NOW);

		$fw = $this->import($this->createDocument(), $this->getInput('pas une date'));

		$this->assertTrue($fw->has('Sale::deliveredAt.check'), (string)$fw);
		$this->assertFalse($fw->has('Document::date.future'), 'une date illisible est aussi dite future');

	}

	/**
	 * Une facture se dit payée ou à régler (R-54) : sans réponse l'import la refuse, à régler elle ne
	 * reçoit aucun règlement, et son PDF reste avec la vente (R-56).
	 */
	public function testImportInvoice(): void {

		$this->setClock(self::NOW);

		$eDocument = $this->readDocument([
			'type' => 'facture',
			'numero' => 'F-2026-12',
			'date_document' => '2026-10-01',
			'base' => 'ht',
			'total' => 136.95,
			'tva' => 11.95,
			'tva_par_taux' => [
				['taux' => 5.5, 'base' => 90.00, 'tva' => 4.95],
				['taux' => 20, 'base' => 35.00, 'tva' => 7.00],
			],
			'acquittee' => FALSE,
		], [
			$this->getArticle('Carottes', 33.33, 5.5),
			$this->getArticle('Poireaux', 33.33, 5.5),
			$this->getArticle('Navets', 23.34, 5.5),
			$this->getArticle('Confiture', 20.00, 20),
			$this->getArticle('Jus de pomme', 15.00, 20),
		], pdf: TRUE, eCustomer: $this->createCustomer(\selling\Customer::PRO, NULL));

		$this->assertEquals(Document::READ, $eDocument['status']);

		foreach(LineLib::getByDocument($eDocument) as $eLine) {
			$eLine['free'] = TRUE;
			LineLib::update($eLine, ['free']);
		}

		$eDocument = $this->getDocument($eDocument);

		$input = $this->getInput('2026-10-01', [\payment\MethodLib::CASH => 136.95]);

		// La facture du décor n'imprime pas d'émetteur : la lecture le laisse à confirmer (CL-83)
		$this->assertEquals(FALSE, $eDocument['sellerConfirmed']);
		$this->assertTrue($this->import($eDocument, ['paid' => '0'] + $input)->has('Document::seller'), 'une facture dont l\'émetteur reste à confirmer');

		DocumentLib::confirmSeller($eDocument);

		$eDocument = $this->getDocument($eDocument);

		$this->assertTrue($this->import($eDocument, $input)->has('Document::paid.check'), 'une facture qui ne se dit ni payée ni à régler');

		$eSale = ImportLib::import($eDocument, ['paid' => '0'] + $input);

		$eSale = \selling\SaleLib::getById($eSale['id']);

		$this->assertEquals(136.95, $eSale['priceIncludingVat']);
		$this->assertEquals(11.95, $eSale['vat'], 'la TVA imprimée de la facture, pas celle recalculée des taux');
		$this->assertEquals(5, \selling\Item::model()->whereSale($eSale)->count(), 'un article par ligne');
		$this->assertEquals(\selling\Sale::NOT_PAID, $eSale['paymentStatus'], 'une facture à régler');
		$this->assertEquals(0, \payment\Payment::model()->whereSale($eSale)->whereStatus(\payment\Payment::PAID)->count(), 'aucun règlement sur une facture à régler');

		$eDocument = $this->getDocument($eDocument);

		$this->assertEquals(Document::IMPORTED, $eDocument['status']);
		$this->assertEquals(1, FileLib::getByDocument($eDocument)->count(), 'le PDF de la facture reste avec la vente (R-56)');

	}

	/**
	 * Le client se propose par le SIREN imprimé, puis par le nom, et jamais quand deux clients
	 * répondent (R-47).
	 */
	public function testCustomerProposed(): void {

		$eCustomer = $this->createCustomer(\selling\Customer::PRO, NULL);
		// Sans build() : il jugerait toute la fiche du formulaire client, qui exige l'adresse et le contact que
		// le décor n'a pas (`createCustomer()`), alors que le cas éprouve la lecture du SIRET en base
		$eCustomer['siret'] = '00000001800010';
		\selling\CustomerLib::update($eCustomer, ['siret']);

		$eCustomer = \selling\CustomerLib::getById($eCustomer['id']);

		$eDocument = new Document(['buyer' => ['name' => 'Un autre nom', 'siren' => '000000018']]);

		$this->assertEquals($eCustomer['id'], DocumentLib::getCustomerProposed($this->eStructure, $eDocument)['id'], 'par le SIREN');

		$eDocument = new Document(['buyer' => ['name' => mb_strtoupper($eCustomer['name']), 'siren' => NULL]]);

		$this->assertEquals($eCustomer['id'], DocumentLib::getCustomerProposed($this->eStructure, $eDocument)['id'], 'par le nom, sans casse');

		$eDocument = new Document(['buyer' => NULL]);

		$this->assertTrue(DocumentLib::getCustomerProposed($this->eStructure, $eDocument)->empty(), 'sans client imprimé');

		// Sans build(), pour la même raison : le cas éprouve la comparaison des noms, pas la saisie de la fiche
		$eCustomerLegal = $this->createCustomer(\selling\Customer::PRO, NULL);
		$eCustomerLegal['legalName'] = 'SARL Les Délices '.$eCustomerLegal['id'];
		\selling\CustomerLib::update($eCustomerLegal, ['legalName']);

		$eDocument = new Document(['buyer' => ['name' => 'sarl les delices '.$eCustomerLegal['id'], 'siren' => NULL]]);

		$this->assertEquals($eCustomerLegal['id'], DocumentLib::getCustomerProposed($this->eStructure, $eDocument)['id'], 'par la raison sociale, sans casse ni accents');

		$eCustomerTwin = $this->createCustomer(\selling\Customer::PRO, NULL);
		// Sans build(), pour la même raison
		$eCustomerTwin['siret'] = '00000001800028';
		\selling\CustomerLib::update($eCustomerTwin, ['siret']);

		$eDocument = new Document(['buyer' => ['name' => NULL, 'siren' => '000000018']]);

		$this->assertTrue(DocumentLib::getCustomerProposed($this->eStructure, $eDocument)->empty(), 'deux clients du même SIREN');

	}

	/**
	 * La saisie de l'écran de vérification : la date de vente, et le partage des paiements, en espèces
	 * par défaut.
	 */
	private function getInput(string $deliveredAt = '2026-10-03', array $payments = [\payment\MethodLib::CASH => 1581.00]): array {

		return ['deliveredAt' => $deliveredAt] + $this->getPaymentsInput($payments);

	}

	/**
	 * Un import qui doit être refusé ou accepté, sans lever : le refus se lit dans le `FailWatch`
	 * rendu.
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
?>
