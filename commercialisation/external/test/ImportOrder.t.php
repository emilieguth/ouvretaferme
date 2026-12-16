<?php
namespace external;

/**
 * L'import d'un bon de commande de plateforme (lot bon de commande, décisions du 2026-10-12) :
 * la lecture sans montant, la quantité vendue tirée du conditionnement, le prix du client, et une vente
 * confirmée, ni livrée ni réglée, sans la marque importée.
 *
 * Les articles reprennent le bon de Pota'Djé du 15/10/2026 (`bc-potadje-15-10.pdf`) : conditionnements
 * imprimés, contenus lus dans le conditionnement ou dans le libellé. Les produits et le client sont ceux
 * du décor, créés dans la transaction de la méthode.
 *
 * Lancement : dev/test package=external file=ImportOrder
 */
class ImportOrderTest extends ImportFixtureTest {

	const DELIVERY = '2026-10-15';

	const HEADER_ORDER = [
		'type' => 'commande',
		'nature' => 'vente',
		'date_livraison' => self::DELIVERY,
		'total' => NULL,
		'tva' => NULL,
		'especes' => NULL,
		'hors_especes' => NULL,
	];

	public function setUp(): void {

		parent::setUp();

		$this->setClock(self::NOW);

	}

	public function testReadsAnOrderWithoutAmounts(): void {

		$eDocument = $this->readOrder();

		$this->assertEquals(Document::ORDER, $eDocument['type']);
		$this->assertEquals(Document::READ, $eDocument['status']);
		$this->assertEquals(self::DELIVERY, $eDocument['date'], 'la date de livraison commandée, à venir');
		$this->assertEquals(NULL, $eDocument['amountIncludingVat']);

		$this->assertEquals(6, LineLib::getByDocument($eDocument)->count(), 'la ligne commandée à zéro n\'est pas reprise');

		$eLine = $this->getLine($eDocument, 'Echalotes');

		$this->assertEquals(10.0, $eLine['quantity']);
		$this->assertEquals('kg', $eLine['unit']['fqn'], 'le contenu se range dans le kilo de la structure');
		$this->assertEquals(0.25, $eLine['packaging']);
		$this->assertEquals('Sachet 250 g', $eLine['unitPrinted']);
		$this->assertEquals(NULL, $eLine['amountIncludingVat']);

		$this->assertEquals(1.3, $this->getLine($eDocument, 'Courge Butternut (pièce, env.1,3kg)')['packaging'], 'le poids d\'une pièce imprimé dans le libellé');
		$this->assertEquals(NULL, $this->getLine($eDocument, 'Oeufs Bio')['packaging'], 'six oeufs ne sont ni un poids ni un volume');
		$this->assertEquals(NULL, $this->getLine($eDocument, 'Pâtisson jaune ou blanc')['packaging']);

	}

	/**
	 * Un bon de commande s'importe en vente confirmée, que l'identité légale ne retient pas : sa fiche ne
	 * la demande pas, même à une structure sans ville légale, copie passée à `fillRead()`.
	 */
	public function testOrderDoesNotAskLegalInfo(): void {

		$eDocument = $this->readOrder();
		$eDocument['customer'] = \selling\CustomerLib::getById($eDocument['customer']);

		$eStructure = clone \structure\StructureLib::getById($this->eStructure['id']);
		$eStructure['legalCity'] = NULL;

		if($this->assertDecorPresent($eStructure->isLegalInfo() === FALSE, 'une structure juridique sans identité légale complète') === FALSE) {
			return;
		}

		DocumentLib::fillRead($eDocument, $eStructure, LineLib::getByDocument($eDocument));

		$this->assertEquals([], $eDocument['legalMissing']);

	}

	public function testComputesTheNumberSold(): void {

		$eUnitKg = \product\UnitLib::getOneByStructure($this->eStructure, 'kg');
		$eUnitOne = \product\UnitLib::getOneByStructure($this->eStructure, 'one');

		$eProductKg = new \product\Product(['unit' => $eUnitKg]);
		$eProductOne = new \product\Product(['unit' => $eUnitOne]);
		$eProductBunch = new \product\Product(['unit' => \product\UnitLib::getOneByStructure($this->eStructure, 'bunch')]);
		$eProductNone = new \product\Product(['unit' => new \product\Unit()]);

		$line = fn(?float $quantity, \product\Unit $eUnit, ?float $packaging, ?float $quantitySale = NULL, ?float $amountIncludingVat = NULL) => new Line(['document' => new Document(['pricing' => NULL]), 'free' => FALSE, 'quantity' => $quantity, 'unit' => $eUnit, 'packaging' => $packaging, 'quantitySale' => $quantitySale, 'amountIncludingVat' => $amountIncludingVat, 'amountExcludingVatPrinted' => NULL]);

		$this->assertEquals(2.5, LineLib::getNumberOrder($line(10, $eUnitKg, 0.25), $eProductKg), 'dix sachets de 250 g font 2,5 kg');
		$this->assertEquals(10.0, LineLib::getNumberOrder($line(10, $eUnitKg, 0.5), $eProductBunch), 'dix bottes de 500 g vendues à la botte');
		$this->assertEquals(33.0, LineLib::getNumberOrder($line(33, $eUnitOne, NULL), $eProductOne), '33 boîtes d\'oeufs vendues à la pièce');
		$this->assertEquals(33.0, LineLib::getNumberOrder($line(33, new \product\Unit(), NULL), $eProductNone));
		$this->assertEquals(5.0, LineLib::getNumberOrder($line(5, $eUnitKg, NULL), $eProductKg), 'une quantité imprimée en kilos');
		$this->assertEquals(NULL, LineLib::getNumberOrder($line(3, $eUnitOne, NULL), $eProductKg), 'une pièce sans son poids ne se vend pas au kilo');
		$this->assertEquals(NULL, LineLib::getNumberOrder($line(3, new \product\Unit(), NULL), $eProductKg), 'une quantité sans unité ni montant ne dit pas ce qui est commandé');
		$this->assertEquals(2.642, LineLib::getNumberOrder($line(2.642, new \product\Unit(), NULL, amountIncludingVat: 42.27), $eProductKg), 'une ligne d\'état de dépôt-vente sans unité se lit dans celle du produit');
		$this->assertEquals(NULL, LineLib::getNumberOrder($line(3, $eUnitOne, NULL, amountIncludingVat: 4.50), $eProductKg), 'une unité lue qui ne se convertit pas reste à saisir, montant ou non');
		$this->assertEquals(NULL, LineLib::getNumberOrder($line(NULL, $eUnitKg, NULL), $eProductKg), 'une quantité qui n\'est pas lue ne vaut pas zéro');
		$this->assertEquals(3.9, LineLib::getNumberOrder($line(3, $eUnitOne, NULL, 3.9), $eProductKg), 'la quantité saisie dans « Vente » l\'emporte');
		$this->assertEquals(0.3, LineLib::getNumberOrder($line(NULL, new \product\Unit(), NULL, 0.3), $eProductKg), 'y compris sur une ligne lue sans quantité');

	}

	public function testImportsAConfirmedSaleAtTheCustomerPrice(): void {

		$eCustomer = $this->createCustomer(\selling\Customer::PRO, NULL, discount: 10);

		$eDocument = $this->readOrder($eCustomer);
		$products = $this->createProducts();

		\selling\GridLib::create(new \selling\Grid([
			'structure' => $this->eStructure,
			'customer' => $eCustomer,
			'group' => new \selling\CustomerGroup(),
			'product' => $products['Rhubarbe'],
			'price' => 3.5,
			'priceInitial' => NULL,
		]));

		$this->associate($eDocument, $products);

		$fw = $this->import($eDocument);

		$this->assertTrue($fw->has('Document::quantityMissing'), 'le pâtisson commandé à la pièce attend sa quantité en kilos : '.$fw);

		$this->setQuantitySale($eDocument, 'Pâtisson jaune ou blanc', 3.0);

		$eSale = ImportLib::import($this->getDocument($eDocument), ['deliveredAt' => self::DELIVERY]);

		$this->assertEquals(\selling\Sale::CONFIRMED, $eSale['preparationStatus'], 'ni livrée');
		$this->assertFalse($eSale['imported'], 'sans la marque importée : bon de livraison et facture restent possibles');
		$this->assertEquals(self::DELIVERY, $eSale['deliveredAt']);
		$this->assertEquals(10, $eSale['discountPercent'], 'la remise permanente du client, comme sur une vente saisie');

		$items = $this->getItems($eSale);

		$this->assertEquals([2.5, NULL, 6.0], $this->describe($items['échalote']), 'dix sachets de 250 g, au prix pro');
		$this->assertEquals([33.0, NULL, 2.1], $this->describe($items['oeuf']), '33 boîtes, vendues à la pièce');
		$this->assertEquals([19.5, NULL, 2.5], $this->describe($items['courge butternut']), '15 pièces de 1,3 kg');
		$this->assertEquals([3.0, NULL, 2.2], $this->describe($items['patisson']), 'trois kilos saisis');
		$this->assertEquals([5.0, NULL, 3.5], $this->describe($items['rhubarbe']), 'dix bottes de 500 g, au prix de la grille');
		$this->assertEquals([15.0, 0.5, 2.8], $this->describe($items['oignon jaune']), 'le colis pro de 500 g est celui du sachet');

		$eDocument = $this->getDocument($eDocument);

		$this->assertEquals(Document::IMPORTED, $eDocument['status']);
		$this->assertEquals($eSale['id'], $eDocument['sale']['id']);

	}

	public function testRefusesASecondOrderForTheSameDelivery(): void {

		$eCustomer = $this->createCustomer(\selling\Customer::PRO, NULL);
		$products = $this->createProducts();

		$eDocument = $this->readOrder($eCustomer);
		$this->associate($eDocument, $products);
		$this->setQuantitySale($eDocument, 'Pâtisson jaune ou blanc', 3.0);

		ImportLib::import($this->getDocument($eDocument), ['deliveredAt' => self::DELIVERY]);

		$eDocumentSecond = $this->readOrder($eCustomer);
		$this->associate($eDocumentSecond, $products);
		$this->setQuantitySale($eDocumentSecond, 'Pâtisson jaune ou blanc', 3.0);

		$this->assertTrue($this->import($eDocumentSecond)->has('Document::duplicateOrder'), 'un seul bon de commande par livraison et par client');

		$fw = $this->import($eDocumentSecond, '2026-10-16');

		$this->assertFalse($fw->has('Document::duplicateOrder'), 'une autre livraison : '.$fw);

	}

	/**
	 * Une ligne sans montant imprimé prend le prix du client (`Line::amountIncludingVat`), même quand sa TVA
	 * est restée à déduire sans taux (`DocumentLib::isVatUnprinted()`) : il n'y a aucune TVA à tirer d'un
	 * montant absent. Constaté en production le 07/12, où l'import levait sur la ligne.
	 */
	public function testImportsALineWithoutAmountWhoseVatIsUnprinted(): void {

		$eCustomer = $this->createCustomer(\selling\Customer::PRO, NULL);
		$products = $this->createProducts();

		$eDocument = $this->readOrder($eCustomer);
		$this->associate($eDocument, $products);
		$this->setQuantitySale($eDocument, 'Pâtisson jaune ou blanc', 3.0);

		$eLine = $this->getLine($eDocument, 'Echalotes');
		$eLine['vatDeduced'] = TRUE;
		$eLine['vatRate'] = NULL;

		Line::model()->update($eLine, ['vatDeduced' => TRUE, 'vatRate' => NULL]);

		$eLine = $this->getLine($eDocument, 'Echalotes');

		if($this->assertDecorPresent($eLine['amountIncludingVat'] === NULL and DocumentLib::isVatUnprinted($eLine), 'une ligne sans montant dont la TVA reste à déduire') === FALSE) {
			return;
		}

		$eSale = ImportLib::import($this->getDocument($eDocument), ['deliveredAt' => self::DELIVERY]);

		$this->assertEquals([2.5, NULL, 6.0], $this->describe($this->getItems($eSale)['échalote']), 'dix sachets de 250 g, au prix pro');

	}

	/**
	 * Une commande reprend le taux de la TVA du produit (`ItemLib::getNew()`), jamais celui d'une ligne déjà
	 * vendue : une ligne ancienne à un taux hors de la grille de métropole ne fait pas refuser l'import par
	 * `Item::vatRate.legal`, et garde son taux.
	 */
	public function testImportsAnOrderBesideAnOldLineOutOfTheGrid(): void {

		$eStructure = \structure\StructureLib::getById($this->eStructure['id'], \structure\Structure::getSelection() + ['legalCountry', 'legalPostcode']);

		if($this->assertDecorPresent(\product\ProductSetting::getVatRatesControlled($eStructure) !== NULL, 'une structure de métropole, dont les taux sont contrôlés') === FALSE) {
			return;
		}

		$eCustomer = $this->createCustomer(\selling\Customer::PRO, NULL);
		$products = $this->createProducts();

		$eDocument = $this->readOrder($eCustomer);
		$this->associate($eDocument, $products);
		$this->setQuantitySale($eDocument, 'Pâtisson jaune ou blanc', 3.0);

		$eSaleOld = ImportLib::import($this->getDocument($eDocument), ['deliveredAt' => self::DELIVERY]);

		// Sans build() : la ligne ancienne porte un taux que l'étape legal refuse aujourd'hui, celui d'une vente
		// enregistrée avant le contrôle
		\selling\Item::model()
			->whereSale($eSaleOld)
			->whereProduct($products['Echalotes'])
			->update(['vatRate' => 5.96]);

		$eDocumentNext = $this->readOrder($eCustomer);
		$this->associate($eDocumentNext, $products);
		$this->setQuantitySale($eDocumentNext, 'Pâtisson jaune ou blanc', 3.0);

		$fw = $this->import($eDocumentNext, '2026-10-16');

		$this->assertTrue($fw->ok(), 'la commande suivante s\'importe : '.$fw);

		$eSaleNext = $this->getDocument($eDocumentNext)['sale'];

		$cItem = \selling\Item::model()
			->select(['sale', 'vatRate'])
			->whereSale('IN', [$eSaleOld['id'], $eSaleNext['id']])
			->whereProduct($products['Echalotes'])
			->getCollection();

		$vatRates = [];

		foreach($cItem as $eItem) {
			$vatRates[$eItem['sale']['id']] = $eItem['vatRate'];
		}

		$this->assertEquals(5.96, $vatRates[$eSaleOld['id']], 'la ligne ancienne garde son taux');
		$this->assertEquals((float)\product\ProductSetting::getVatRate($eStructure, $products['Echalotes']['vat']), $vatRates[$eSaleNext['id']], 'la ligne neuve prend le taux du produit, dans la grille');

	}

	public function testRefusesALineWithoutProduct(): void {

		$eDocument = $this->readOrder();

		$this->assertTrue($this->import($eDocument)->has('Document::openOrder'), 'aucune ligne associée');

		$eLine = LineLib::getByDocument($eDocument)->first();

		$fw = new \FailWatch();

		$eLine->build(LineLib::getPropertiesUpdate('free'), ['free' => '1'], new \PropertyList('update'));

		$this->assertTrue($fw->has('Line::free.order'), 'une commande ne se vend pas sans produit');

	}

	public function testAcceptsAnyProductOnAnOrderLine(): void {

		$eDocument = $this->readOrder();

		$eLine = $this->getLine($eDocument, 'Pâtisson jaune ou blanc');
		$eProduct = $this->createProduct('Pâtisson', 'kg');

		$fw = new \FailWatch();

		$eLine->build(LineLib::getPropertiesUpdate('product'), ['product' => $eProduct['id']], new \PropertyList('update'));

		$this->assertTrue($fw->ok(), 'une pièce commandée va avec un produit au kilo, la quantité vendue se saisit : '.$fw);

	}

	public function testTellsAPrintedContentFromAPieceWeight(): void {

		$eDocument = $this->readOrder();

		$this->assertTrue($this->getLine($eDocument, 'Echalotes')->isContentPrinted(), 'le sachet imprime ses 250 g');
		$this->assertFalse($this->getLine($eDocument, 'Pâtisson jaune ou blanc')->isContentPrinted(), 'une pièce n\'imprime pas son poids');
		$this->assertFalse($this->getLine($eDocument, 'Courge Butternut (pièce, env.1,3kg)')->isContentPrinted(), 'le poids vient du libellé');

	}

	public function testLeavesTheTotalUnknownWhileALineWaits(): void {

		$eCustomer = $this->createCustomer(\selling\Customer::PRO, NULL, discount: 10);

		$eDocument = $this->readOrder($eCustomer);
		$this->associate($eDocument, $this->createProducts());

		$eDocument = $this->getDocument($eDocument);
		DocumentLib::fillState($eDocument, $this->eStructure, LineLib::getByDocument($eDocument));

		$eSale = ImportLib::getSaleOrder($this->eStructure, $eCustomer, $eDocument['cLine'], $eDocument['control']['suggestions']);

		$eItem = $eSale['cItem'][$this->getLine($eDocument, 'Pâtisson jaune ou blanc')['id']];

		$this->assertEquals([NULL, NULL], [$eItem['number'], $eItem['netPriceIncludingVat']], 'le pâtisson attend sa quantité en kilos');
		$this->assertFalse($eSale['priceComplete'], 'le total ne s\'annonce pas tant qu\'une ligne attend');
		$this->assertTrue($eSale['priceExcludingVat'] > 0.0, 'les autres lignes gardent leur prix');

	}

	public function testPrefersThePriceEnteredOnTheLine(): void {

		$eCustomer = $this->createCustomer(\selling\Customer::PRO, NULL, discount: 10);
		$products = $this->createProducts();

		$eDocument = $this->readOrder($eCustomer);
		$this->associate($eDocument, $products);
		$this->setQuantitySale($eDocument, 'Pâtisson jaune ou blanc', 3.0);

		$eLine = $this->getLine($eDocument, 'Echalotes');
		$eLine['document'] = DocumentLib::getById($eLine['document']);

		$fw = new \FailWatch();
		$eLine->build(['unitPrice'], ['unitPrice' => '7'], new \PropertyList('update'));

		$this->assertTrue($fw->ok(), (string)$fw);

		LineLib::update($eLine, ['unitPrice']);

		$eDocument = $this->getDocument($eDocument);
		DocumentLib::fillState($eDocument, $this->eStructure, LineLib::getByDocument($eDocument));

		$eSale = ImportLib::getSaleOrder($this->eStructure, $eCustomer, $eDocument['cLine'], $eDocument['control']['suggestions']);

		$eItem = $eSale['cItem'][$eLine['id']];

		$this->assertEquals(7.0, $eItem['unitPrice'], 'le prix saisi l\'emporte sur le prix pro de 6 €');
		$this->assertEquals(10, $eSale['discountPercent']);
		$this->assertEquals(round($eSale['priceInitial'] * 0.9, 2), round($eSale['priceExcludingVat'], 2), 'la remise de 10 % s\'applique au total');

		$eSaleImported = ImportLib::import($this->getDocument($eDocument), ['deliveredAt' => self::DELIVERY]);

		$this->assertEquals(7.0, $this->getItems($eSaleImported)['échalote']['unitPrice'], 'la vente créée porte le prix saisi');
		$this->assertEquals($eSale['priceExcludingVat'], \selling\SaleLib::getById($eSaleImported['id'])['priceExcludingVat'], 'l\'écran annonce le total de la vente créée');

	}

	/**
	 * Un prix saisi l'était pour un client et pour un produit : changer l'un ou l'autre ramène la ligne
	 * au prix du client.
	 */
	public function testForgetsTheEnteredPriceWhenCustomerOrProductChanges(): void {

		$products = $this->createProducts();

		$eDocument = $this->readOrder($this->createCustomer(\selling\Customer::PRO, NULL));
		$this->associate($eDocument, $products);

		$this->setUnitPrice($eDocument, 'Echalotes', 7.0);
		$this->setUnitPrice($eDocument, 'Rhubarbe', 5.0);

		$eDocument = $this->getDocument($eDocument);
		$eDocument['customer'] = $this->createCustomer(\selling\Customer::PRO, NULL);

		DocumentLib::update($eDocument, ['customer']);

		$this->assertEquals(NULL, $this->getLine($eDocument, 'Echalotes')['unitPrice'], 'le changement de client efface le prix saisi');
		$this->assertEquals(NULL, $this->getLine($eDocument, 'Rhubarbe')['unitPrice'], 'sur toutes les lignes du bon');

		$this->setUnitPrice($eDocument, 'Echalotes', 7.0);

		$eLine = $this->getLine($eDocument, 'Echalotes');
		$eLine['product'] = $products['Rhubarbe'];

		LineLib::associate($eLine, 'product');

		$this->assertEquals(NULL, $this->getLine($eDocument, 'Echalotes')['unitPrice'], 'un autre produit associé efface le prix saisi');

		$this->setQuantitySale($eDocument, 'Echalotes', 4.0);

		$eLine = $this->getLine($eDocument, 'Echalotes');
		$eLine['product'] = $products['Echalotes'];

		LineLib::associate($eLine, 'product');

		$this->assertEquals(NULL, $this->getLine($eDocument, 'Echalotes')['quantitySale'], 'la quantité saisie l\'était dans l\'unité du produit d\'avant');

	}

	public function testRefusesAnOrderLineAtZero(): void {

		$eDocument = $this->readOrder();

		$eLine = $this->getLine($eDocument, 'Echalotes');
		$eLine['document'] = DocumentLib::getById($eLine['document']);

		$build = function(string $quantitySale) use($eLine): \FailWatch {

			$fw = new \FailWatch();
			$eLine->build(['quantitySale'], ['quantitySale' => $quantitySale], new \PropertyList('update'));

			return $fw;

		};

		$this->assertTrue($build('0')->has('Line::quantitySale.zero'), 'un article qui n\'est plus commandé se supprime');
		$this->assertTrue($build('0.0004')->has('Line::quantitySale.check'), '0.0004 porte une décimale de plus que la colonne, que la base arrondirait à zéro');
		$this->assertTrue($build('')->has('Line::quantitySale.required'), 'une quantité vidée ne rend pas la ligne à compléter');
		$this->assertTrue($build('4')->ok());

	}

	public function testOpensTheLinePanelOnTicketsAndReadAmounts(): void {

		$eLine = $this->getLine($this->readOrder(), 'Echalotes');
		$eLine['document'] = DocumentLib::getById($eLine['document']);

		$this->assertFalse($eLine->acceptUpdateLine(), 'la quantité d\'une commande se saisit dans « Vente »');

		$eLine['amountIncludingVat'] = 2.50;

		$this->assertTrue($eLine->acceptUpdateLine(), 'une ligne de commande qui porte un montant lu se corrige dans son panneau');

		$eLine = LineLib::getByDocument($this->createDocument())->first();

		$this->assertTrue($eLine->acceptUpdateLine(), 'la ligne d\'un ticket se corrige dans son panneau');

	}

	public function testRefusesANegativeEnteredPrice(): void {

		$eDocument = $this->readOrder();
		$this->associate($eDocument, $this->createProducts());

		$eLine = $this->getLine($eDocument, 'Echalotes');
		$eLine['document'] = DocumentLib::getById($eLine['document']);

		$fw = new \FailWatch();
		$eLine->build(['unitPrice'], ['unitPrice' => '-1'], new \PropertyList('update'));

		$this->assertTrue($fw->has('Line::unitPrice.check'), 'un prix négatif est refusé');

		$fw = new \FailWatch();
		$eLine->build(['unitPrice'], ['unitPrice' => '0'], new \PropertyList('update'));

		$this->assertTrue($fw->ok(), 'un prix nul se saisit : '.$fw);

	}

	private function readOrder(\selling\Customer $eCustomer = new \selling\Customer()): Document {

		return $this->readDocument(self::HEADER_ORDER, [
			$this->getArticleOrder('15474', 'Courge Butternut (pièce, env.1,3kg)', 15, 'Pièce', ['quantite' => 1.3, 'unite' => 'kg']),
			$this->getArticleOrder('15481', 'Echalotes', 10, 'Sachet 250 g', ['quantite' => 250, 'unite' => 'g']),
			$this->getArticleOrder('15502', 'Oeufs Bio', 33, 'Boite de 6 oeufs', NULL),
			$this->getArticleOrder('15513', 'Oignons jaunes', 15, 'Sachet 500 g', ['quantite' => 500, 'unite' => 'g']),
			$this->getArticleOrder('15520', 'Pâtisson jaune ou blanc', 3, 'Pièce', NULL),
			$this->getArticleOrder('15533', 'Poireaux', 0, 'Botte', NULL),
			$this->getArticleOrder('15541', 'Rhubarbe', 10, 'Botte 500 g', ['quantite' => 500, 'unite' => 'g']),
		], pdf: TRUE, eCustomer: $eCustomer);

	}

	private function getArticleOrder(string $number, string $label, float $quantity, ?string $packaging, ?array $content): array {

		return [
			'numero' => $number,
			'libelle' => $label,
			'quantite' => $quantity,
			'unite' => NULL,
			'pieces' => NULL,
			'passages' => NULL,
			'montant' => NULL,
			'montant_ht' => NULL,
			'tva' => NULL,
			'taux' => NULL,
			'conditionnement' => $packaging,
			'contenu' => $content,
			'photo' => 1,
		];

	}

	/**
	 * Les produits de la plateforme, vendus aux professionnels : au kilo, à la pièce pour les oeufs, et
	 * en colis de 500 g pour les oignons.
	 */
	private function createProducts(): array {

		return [
			'Courge Butternut (pièce, env.1,3kg)' => $this->createProductPro('courge butternut', 'kg', 2.5),
			'Echalotes' => $this->createProductPro('échalote', 'kg', 6.0),
			'Oeufs Bio' => $this->createProductPro('oeuf', 'one', 2.1),
			'Oignons jaunes' => $this->createProductPro('oignon jaune', 'kg', 2.8, 0.5),
			'Pâtisson jaune ou blanc' => $this->createProductPro('patisson', 'kg', 2.2),
			'Rhubarbe' => $this->createProductPro('rhubarbe', 'kg', 4.0),
		];

	}

	private function createProductPro(string $name, string $unit, float $proPrice, ?float $proPackaging = NULL): \product\Product {

		$eProduct = new \product\Product([
			'structure' => $this->eStructure,
			'status' => \product\Product::ACTIVE,
			'profile' => \product\Product::PLANT,
			'name' => $name,
			'unit' => \product\UnitLib::getOneByStructure($this->eStructure, $unit),
			'plant' => new \plant\Plant(),
			'duplicateOf' => new \product\Product(),
			'vat' => 2,
			'organic' => \product\Product::NO,
			'qualities' => new \Set([]),
			'private' => FALSE,
			'privatePrice' => NULL,
			'pro' => TRUE,
			'proPrice' => $proPrice,
			'proPackaging' => $proPackaging,
		]);

		// Sans build() : il jugerait la saisie du formulaire produit, que le test fixe à des valeurs valides ;
		// le test éprouve le prix que l'import en tire, pas la création du produit
		\product\ProductLib::create($eProduct);

		return \product\ProductLib::getById($eProduct['id']);

	}

	private function setQuantitySale(Document $eDocument, string $label, float $quantitySale): void {

		$eLine = $this->getLine($eDocument, $label);
		$eLine['quantitySale'] = $quantitySale;

		LineLib::update($eLine, ['quantitySale']);

	}

	private function setUnitPrice(Document $eDocument, string $label, float $unitPrice): void {

		$eLine = $this->getLine($eDocument, $label);
		$eLine['unitPrice'] = $unitPrice;

		LineLib::update($eLine, ['unitPrice']);

	}

	private function getLine(Document $eDocument, string $label): Line {
		return LineLib::getByDocument($eDocument)->find(fn(Line $eLine) => $eLine['label'] === $label, limit: 1);
	}

	private function import(Document $eDocument, string $deliveredAt = self::DELIVERY): \FailWatch {

		$fw = new \FailWatch();

		try {
			ImportLib::import($this->getDocument($eDocument), ['deliveredAt' => $deliveredAt]);
		} catch(\FailAction) {
		}

		return $fw;

	}

	private function getItems(\selling\Sale $eSale): array {

		$cItem = \selling\Item::model()
			->select(['name', 'number', 'packaging', 'unitPrice'])
			->whereSale($eSale)
			->getCollection();

		$items = [];

		foreach($cItem as $eItem) {
			$items[$eItem['name']] = $eItem;
		}

		return $items;

	}

	private function describe(\selling\Item $eItem): array {
		return [$eItem['number'], $eItem['packaging'], $eItem['unitPrice']];
	}

}
?>
