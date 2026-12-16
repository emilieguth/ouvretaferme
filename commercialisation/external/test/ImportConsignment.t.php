<?php
namespace external;

/**
 * L'état de dépôt-vente qu'un magasin de producteurs remet à un producteur pour une période (lot
 * dépôt-vente, demandé le 2026-10-26) : une commande d'une seule vente au magasin, que le
 * client choisi à l'écran représente, et dont la date se saisit puisque l'état n'en imprime pas.
 *
 * L'état lu reprend la forme de celui de la recette du 26/10 : six lignes au conditionnement imprimé,
 * leurs montants, le total, ni date, ni numéro, ni magasin, et l'en-tête du producteur. Le producteur,
 * les articles et les montants sont inventés.
 *
 * Lancement : dev/test package=external file=ImportConsignment
 */
class ImportConsignmentTest extends ImportFixtureTest {

	const DELIVERY = '2026-10-04';

	const HEADER_CONSIGNMENT = [
		'type' => 'commande',
		'depot_vente' => TRUE,
		'releve_ventes' => FALSE,
		'nature' => 'vente',
		'rapport' => NULL,
		'balance' => NULL,
		'total' => 44.10,
		'tva' => 2.30,
		'especes' => NULL,
		'hors_especes' => NULL,
		'tickets' => NULL,
		'commission' => 1.76,
		'emetteur' => ['nom' => 'Les Confitures du Vallon', 'siren' => NULL, 'tva' => NULL, 'adresse' => NULL, 'email' => NULL],
	];

	public function setUp(): void {

		parent::setUp();

		$this->setClock(self::NOW);

	}

	public function testReadsTheStatementAsASingleOrder(): void {

		$eDocument = $this->readConsignment();

		$this->assertEquals(Document::ORDER, $eDocument['type']);
		$this->assertEquals(Document::READ, $eDocument['status'], 'une seule vente, aucun refus');
		$this->assertEquals(NULL, $eDocument['date'], 'l\'état n\'imprime aucune date, rien n\'en est deviné');

		$cLine = LineLib::getByDocument($eDocument);

		$this->assertEquals(6, $cLine->count());
		$this->assertEquals(['Pot 220 g', 'Pot 220 g', 'Pot 500 g', 'Pot 90 g', 'Pot 200 g', 'Barquette 200 g'], array_values($cLine->getColumn('unitPrinted')), 'le conditionnement imprimé de chaque ligne');

	}

	public function testKeepsANegativeAmount(): void {

		$eDocument = $this->readDocument(self::HEADER_CONSIGNMENT, [
			$this->getArticleConsignment('Confiture de fraises', 2, 9.00, 'Pot 220 g', 220),
			$this->getArticleConsignment('Retour confiture de fraises', 1, -4.50, 'Pot 220 g', 220),
		], pdf: TRUE);

		$amounts = [];

		foreach(LineLib::getByDocument($eDocument) as $eLine) {
			$amounts[$eLine['label']] = $eLine['amountIncludingVat'];
		}

		$this->assertEquals(['Confiture de fraises' => 9.00, 'Retour confiture de fraises' => -4.50], $amounts, 'un retour garde son montant négatif');

		$this->associate($eDocument, ['Confiture de fraises' => $this->createProduct('confiture de fraises')]);

		$eLine = LineLib::getByDocument($eDocument)->find(fn(Line $eLine) => $eLine['label'] === 'Retour confiture de fraises', limit: 1);
		$eLine['document'] = DocumentLib::getById($eLine['document']);

		$fw = new \FailWatch();
		$eLine->build(LineLib::getPropertiesUpdate('free'), ['free' => '1'], new \PropertyList('update'));

		$this->assertTrue($fw->ok(), (string)$fw);

		LineLib::update($eLine, ['free']);

		$eSale = ImportLib::import($this->getDocument($eDocument), ['deliveredAt' => self::DELIVERY]);

		$items = $this->getSaleItems($eSale);

		$this->assertEquals(-4.50, $items['Retour confiture de fraises']['price'], 'le retour, sans produit, s\'importe à son montant négatif');

		$eSale = \selling\SaleLib::getById($eSale['id']);

		$this->assertEquals(4.50, $eSale['priceIncludingVat'], 'le retour se déduit du total de l\'état');

	}

	public function testImportsOnlyWithADate(): void {

		$eDocument = $this->readConsignment();
		$this->associate($eDocument, $this->createProducts());

		$fw = new \FailWatch();

		try {
			ImportLib::import($this->getDocument($eDocument), ['deliveredAt' => NULL]);
		} catch(\FailAction) {
		}

		$this->assertTrue($fw->has('Sale::deliveredAt.check'), 'sans date imprimée, la date se saisit : '.$fw);

		$eSale = ImportLib::import($this->getDocument($eDocument), ['deliveredAt' => self::DELIVERY]);

		$this->assertEquals(\selling\Sale::CONFIRMED, $eSale['preparationStatus'], 'une vente confirmée, ni livrée');
		$this->assertEquals(self::DELIVERY, $eSale['deliveredAt']);
		$this->assertEquals(6, \selling\Item::model()->whereSale($eSale)->count(), 'une vente de six articles au magasin');

	}

	/**
	 * Le montant imprimé fait le prix de l'article, au kilo du produit : 9,00 € pour deux pots de 220 g
	 * se vendent 0,44 kg à 20,45 €/kg, et la vente retombe sur le total de l'état, sans règlement.
	 */
	public function testImportsThePrintedAmounts(): void {

		$eDocument = $this->readConsignment();
		$this->associate($eDocument, $this->createProducts());

		$eSale = ImportLib::import($this->getDocument($eDocument), ['deliveredAt' => self::DELIVERY]);

		$items = $this->getSaleItems($eSale);

		$this->assertEquals([9.00, 4.50, 14.40, 9.60, 3.30, 3.30], array_values(array_map(fn(\selling\Item $eItem) => $eItem['price'], $items)));
		$this->assertEquals(0.44, $items['confiture de fraises']['number']);
		$this->assertEquals(20.45, $items['confiture de fraises']['unitPrice']);
		$this->assertEquals(\selling\Item::PRICE, $items['confiture de fraises']['locked']);

		$eSale = \selling\SaleLib::getById($eSale['id']);

		$this->assertEquals(44.10, $eSale['priceIncludingVat'], 'le total de l\'état');
		$this->assertEquals(\selling\Sale::NOT_PAID, $eSale['paymentStatus'], 'la vente arrive non réglée');

	}

	/**
	 * Un état imprimé hors taxes se ramène à la base de la vente : le montant pour un professionnel,
	 * le montant augmenté de sa TVA pour un particulier.
	 */
	public function testExcludingVatStatement(): void {

		$header = ['base' => 'ht', 'total' => 41.80] + self::HEADER_CONSIGNMENT;
		$articles = [
			$this->getArticleConsignment('Confiture de fraises', 2, 8.53, 'Pot 220 g', 220),
			$this->getArticleConsignment('Miel de fleurs', 2, 13.65, 'Pot 500 g', 500),
		];
		$products = [
			'Confiture de fraises' => $this->createProduct('confiture de fraises'),
			'Miel de fleurs' => $this->createProduct('miel de fleurs'),
		];

		$eCustomerPro = $this->createCustomer(\selling\Customer::PRO, NULL);
		$eDocument = $this->readDocument($header, $articles, pdf: TRUE, eCustomer: $eCustomerPro);

		$items = $this->getItemsPreview($this->associate($eDocument, $products), $eCustomerPro);

		$this->assertEquals(8.53, $items['Confiture de fraises']['price'], 'hors taxes pour un professionnel');
		$this->assertEquals(13.65, $items['Miel de fleurs']['price']);

		$eCustomerPrivate = $this->getCustomer();
		$eDocument = $this->readDocument($header, $articles, pdf: TRUE, eCustomer: $eCustomerPrivate);

		$items = $this->getItemsPreview($this->associate($eDocument, $products), $eCustomerPrivate);

		$this->assertEquals(9.00, $items['Confiture de fraises']['price'], 'TVA comprise pour un particulier');
		$this->assertEquals(14.40, $items['Miel de fleurs']['price']);

	}

	/** Un produit vendu à la pièce prend le prix du pot. */
	public function testProductSoldByThePiece(): void {

		$eDocument = $this->readConsignment();
		$items = $this->getItemsPreview($this->associate($eDocument, ['Confiture de fraises' => $this->createProduct('confiture de fraises', 'one')]), $this->getCustomer());

		$this->assertEquals(2.0, $items['Confiture de fraises']['number']);
		$this->assertEquals(4.50, $items['Confiture de fraises']['unitPrice']);
		$this->assertEquals(9.00, $items['Confiture de fraises']['price']);

	}

	/**
	 * Une ligne dont le taux reste inconnu garde son montant TTC imprimé (décidé le 2026-11-05) : sa TVA
	 * suit le taux du produit associé, ce qui ramène le prix d'un professionnel au hors taxes, et une
	 * ligne sans produit reste à corriger à l'écran.
	 */
	public function testLineWithoutRateKeepsThePrintedAmount(): void {

		$eDocument = $this->readDocument(self::HEADER_CONSIGNMENT, [
			$this->getArticleConsignment('Confiture de fraises', 2, 9.00, 'Pot 220 g', 220),
			['taux' => NULL] + $this->getArticleConsignment('Miel de fleurs', 2, 14.40, 'Pot 500 g', 500),
			['taux' => NULL] + $this->getArticleConsignment('Sirop de sureau', 1, 6.00, 'Bouteille 50 cl', 500),
		], pdf: TRUE);

		$cLine = $this->associate($eDocument, [
			'Confiture de fraises' => $this->createProduct('confiture de fraises'),
			'Miel de fleurs' => $this->createProduct('miel de fleurs'),
		]);

		$this->assertEquals([9.00, 14.40, 6.00], $cLine->makeArray(fn(Line $eLine) => $eLine['amountIncludingVat']), 'chaque ligne garde son montant');
		$this->assertEquals([5.5, NULL, NULL], $cLine->makeArray(fn(Line $eLine) => $eLine['vatRate']), 'le taux inconnu reste vide');

		$cLineAssociated = $cLine->find(fn(Line $eLine) => $eLine['product']->notEmpty());

		$items = $this->getItemsPreview($cLineAssociated, $this->getCustomer());

		$this->assertEquals(14.40, $items['Miel de fleurs']['price'], 'TVA comprise pour un particulier');

		$items = $this->getItemsPreview($cLineAssociated, $this->createCustomer(\selling\Customer::PRO, NULL));

		$this->assertEquals(13.65, $items['Miel de fleurs']['price'], 'hors taxes au taux du produit, 5,5 %, pour un professionnel');

		$eLine = $cLine->find(fn(Line $eLine) => $eLine['label'] === 'Sirop de sureau', limit: 1);
		$eLine['document'] = DocumentLib::getById($eLine['document']);
		$eLine['free'] = TRUE;

		LineLib::update($eLine, ['free']);

		$control = DocumentLib::getControl($this->getDocument($eDocument), LineLib::getByDocument($eDocument), $this->eStructure);

		$this->assertEquals([$eLine['position']], $control['rateUnknown'], 'sans produit, la ligne est à corriger');

	}

	/**
	 * Un état qui imprime le hors taxes et le TTC de chaque ligne, sa colonne TVA en code (« 3 ») et la
	 * ventilation de ses seuls frais à 20 %, comme la facture de commission du 05/11/2026 : le taux de
	 * chaque ligne se tire de ses deux montants, y compris quand leurs arrondis ne passent de l'un à
	 * l'autre à aucun taux au centime (les poires : 9,48 € à 5,5 % font 10,0014 €), la ventilation
	 * des frais ne se répartit pas sur les ventes, et le retour se déduit. Le magasin, les articles et
	 * les montants sont inventés.
	 */
	public function testCommissionStatementWithSalesExcludingAndIncludingVat(): void {

		$header = [
			'base' => 'ttc',
			'total' => 87.01,
			'tva' => 2.40,
			'tva_par_taux' => [
				['taux' => 10, 'base' => 0.0, 'tva' => 0.0],
				['taux' => 20, 'base' => 12.00, 'tva' => 2.40],
				['taux' => 5.5, 'base' => 0.0, 'tva' => 0.0],
			],
			'commission' => 14.40,
		] + self::HEADER_CONSIGNMENT;

		$eDocument = $this->readDocument($header, [
			$this->getArticleStatement('Courge butternut', 12.5, 'kg', 37.91, 40.00),
			$this->getArticleStatement('Pommes reinettes', 8, 'kg', 20.85, 22.00),
			$this->getArticleStatement('Poires williams', 3, 'kg', 9.48, 10.01),
			$this->getArticleStatement('Jus de pomme', 6, NULL, 17.06, 18.00),
			$this->getArticleStatement('Jus de pomme', -1, NULL, -2.84, -3.00),
		], pdf: TRUE);

		$this->assertEquals(Document::READ, $eDocument['status']);
		$this->assertEquals(14.40, $eDocument['commission']);

		$cLine = LineLib::getByDocument($eDocument);

		$this->assertEquals([40.00, 22.00, 10.01, 18.00, -3.00], $cLine->makeArray(fn(Line $eLine) => $eLine['amountIncludingVat']), 'le TTC de chaque vente, le retour compris');
		$this->assertEquals([5.5, 5.5, 5.5, 5.5, 5.5], $cLine->makeArray(fn(Line $eLine) => $eLine['vatRate']), 'le taux des deux montants, jamais le code 3');
		$this->assertEquals([2.09, 1.15, 0.53, 0.94, -0.16], $cLine->makeArray(fn(Line $eLine) => $eLine['vatAmount']), 'TTC moins HT, jamais une part de la TVA des frais');

		$cLine = $this->associate($eDocument, [
			'Courge butternut' => $this->createProduct('courge butternut'),
			'Pommes reinettes' => $this->createProduct('pommes reinettes'),
			'Poires williams' => $this->createProduct('poires williams'),
			'Jus de pomme' => $this->createProduct('jus de pomme', 'one'),
		]);

		$eSalePro = ImportLib::getSaleOrder($this->eStructure, $this->createCustomer(\selling\Customer::PRO, NULL), $cLine);

		$this->assertEquals(82.46, $eSalePro['priceExcludingVat'], 'le magasin : le total hors taxes de l\'état');

		$eSale = \selling\SaleLib::getById(ImportLib::import($this->getDocument($eDocument), ['deliveredAt' => self::DELIVERY])['id']);

		$this->assertEquals(87.01, $eSale['priceIncludingVat'], 'le total TTC des ventes, retour déduit, commission non déduite');

		$cItem = \selling\Item::model()
			->select(['price'])
			->whereSale($eSale)
			->sort('id')
			->getCollection();

		$this->assertEquals([40.00, 22.00, 10.01, 18.00, -3.00], $cItem->makeArray(fn(\selling\Item $eItem) => $eItem['price']), 'le retour est un article de la vente, à son montant négatif');

	}

	/** Le prix saisi sur la ligne l'emporte sur le prix imprimé. */
	public function testTypedUnitPriceWins(): void {

		$eDocument = $this->readConsignment();
		$this->associate($eDocument, $this->createProducts());
		$this->updateLine($eDocument, 'Confiture de fraises', 'unitPrice', 30.0);

		$items = $this->getItemsPreview(LineLib::getByDocument($eDocument), $this->getCustomer());

		$this->assertEquals(13.20, $items['Confiture de fraises']['price']);

	}

	/** Une quantité saisie se vend au prix unitaire de l'état. */
	public function testTypedQuantityKeepsThePrintedUnitPrice(): void {

		$eDocument = $this->readConsignment();
		$this->associate($eDocument, $this->createProducts());
		$this->updateLine($eDocument, 'Confiture de fraises', 'quantitySale', 1.0);

		$items = $this->getItemsPreview(LineLib::getByDocument($eDocument), $this->getCustomer());

		$this->assertEquals(1.0, $items['Confiture de fraises']['number']);
		$this->assertEquals(20.45, $items['Confiture de fraises']['unitPrice']);
		$this->assertEquals(20.45, $items['Confiture de fraises']['price']);

	}

	/**
	 * Une ligne sans unité imprimée, un pot sans poids associé à un produit vendu au kilo, se lit dans
	 * l'unité du produit (décidé le 2026-11-11) : elle garde sa quantité et son montant, sans remise. Une
	 * quantité saisie ensuite garde le prix unitaire lu, et l'écart au montant lu se dit avant l'import.
	 */
	public function testLineWithoutUnitKeepsTheReadQuantity(): void {

		$eCustomer = $this->createCustomer(\selling\Customer::PRIVATE, \selling\Customer::COLLECTIVE, discount: 20);

		$eDocument = $this->readDocument(self::HEADER_CONSIGNMENT, [
			['contenu' => NULL, 'conditionnement' => 'Pot'] + $this->getArticleConsignment('Confiture de fraises', 2, 9.00, 'Pot', 0),
		], pdf: TRUE, eCustomer: $eCustomer);

		$cLine = $this->associate($eDocument, ['Confiture de fraises' => $this->createProduct('confiture de fraises')]);

		$this->assertTrue($cLine->first()['unit']->empty(), 'aucune unité lue');
		$this->assertEquals([], DocumentLib::getControl($this->getDocument($eDocument), LineLib::getByDocument($eDocument), $this->eStructure)['quantityMissing'], 'la quantité lue suffit');

		$eSaleOrder = ImportLib::getSaleOrder($this->eStructure, $eCustomer, $cLine);
		$eItem = $eSaleOrder['cItem']->first();

		$this->assertEquals([2.0, 4.50, 9.00, FALSE], [$eItem['number'], $eItem['unitPrice'], $eItem['price'], $eItem['discountable']], '2 kg à 4,50 €/kg, le montant lu, sans remise');
		$this->assertEquals([0, 9.00, 0.0], [$eSaleOrder['discountPercent'], $eSaleOrder['price'], $eSaleOrder['priceReadGap']], 'la vente au montant lu');

		$this->updateLine($eDocument, 'Confiture de fraises', 'quantitySale', 0.5);

		$eSaleOrder = ImportLib::getSaleOrder($this->eStructure, $eCustomer, LineLib::getByDocument($eDocument));
		$eItem = $eSaleOrder['cItem']->first();

		$this->assertEquals([0.5, 4.50, 2.25], [$eItem['number'], $eItem['unitPrice'], $eItem['price']], '0,5 kg au prix unitaire lu');
		$this->assertEquals([9.00, -6.75, -6.75], [$eItem['priceRead'], $eItem['priceGap'], $eSaleOrder['priceReadGap']], 'l\'écart au montant lu');

	}

	/**
	 * Une ligne dont l'unité ne se convertit pas dans celle du produit, des grammes pour un produit vendu
	 * au litre, attend sa quantité ; saisie, celle-ci porte le montant lu, que l'article garde entier.
	 */
	public function testLineWithoutConversionKeepsThePrintedAmount(): void {

		$eDocument = $this->readDocument(self::HEADER_CONSIGNMENT, [
			['unite' => 'g', 'conditionnement' => NULL, 'contenu' => NULL] + $this->getArticleConsignment('Confiture de fraises', 250, 9.00, '', 0),
		], pdf: TRUE);

		$cLine = $this->associate($eDocument, ['Confiture de fraises' => $this->createProduct('confiture de fraises', 'liter')]);

		$this->assertTrue($cLine->first()['unit']->notEmpty(), 'le gramme est lu');

		$items = $this->getItemsPreview($cLine, $this->getCustomer());

		$this->assertEquals([NULL, NULL], [$items['Confiture de fraises']['number'], $items['Confiture de fraises']['price']], 'la quantité en litres reste à saisir');

		$this->updateLine($eDocument, 'Confiture de fraises', 'quantitySale', 3.0);

		$eSaleOrder = ImportLib::getSaleOrder($this->eStructure, $this->getCustomer(), LineLib::getByDocument($eDocument));
		$eItem = $eSaleOrder['cItem']->first();

		$this->assertEquals([3.0, 3.00, 9.00, \selling\Item::PRICE, FALSE], [$eItem['number'], $eItem['unitPrice'], $eItem['price'], $eItem['locked'], $eItem['discountable']], '3 litres au montant lu');
		$this->assertEquals(0.0, $eSaleOrder['priceReadGap']);

		$eSale = \selling\SaleLib::getById(ImportLib::import($this->getDocument($eDocument), ['deliveredAt' => self::DELIVERY])['id']);

		$this->assertEquals(9.00, $eSale['priceIncludingVat'], 'la vente importée au montant lu');

	}

	/**
	 * Une quantité qui s'arrondit à zéro dans l'unité du produit, 0,4 g pour un produit au kilo, ne donne
	 * aucun prix à l'unité à tirer du montant : la ligne prend le prix du client.
	 */
	public function testQuantityRoundedToZeroTakesTheCustomerPrice(): void {

		$eDocument = $this->readDocument(self::HEADER_CONSIGNMENT, [
			['unite' => 'g', 'conditionnement' => NULL, 'contenu' => NULL] + $this->getArticleConsignment('Confiture de fraises', 0.4, 9.00, '', 0),
		], pdf: TRUE);

		$eProduct = $this->createProduct('confiture de fraises');
		$cLine = $this->associate($eDocument, ['Confiture de fraises' => $eProduct]);

		$this->assertEquals(0.0, LineLib::getNumberRead($cLine->first(), \product\ProductLib::getById($eProduct['id'])), 'la quantité lue s\'arrondit à zéro kilo');

		$items = $this->getItemsPreview($cLine, $this->getCustomer());

		$this->assertEquals(3.00, $items['Confiture de fraises']['unitPrice'], '3,00 €/kg, le prix du client');

	}

	/**
	 * La commission imprimée se garde sur le document pour être signalée, et la vente arrive au total des
	 * articles : elle n'en déduit rien et n'en règle rien.
	 */
	public function testKeepsTheCommissionWithoutDeductingIt(): void {

		$eDocument = $this->readConsignment();

		$this->assertEquals(1.76, $eDocument['commission']);

		$this->associate($eDocument, $this->createProducts());

		$eSale = \selling\SaleLib::getById(ImportLib::import($this->getDocument($eDocument), ['deliveredAt' => self::DELIVERY])['id']);

		$this->assertEquals(44.10, $eSale['priceIncludingVat'], 'rien n\'est déduit');
		$this->assertEquals(\selling\Sale::NOT_PAID, $eSale['paymentStatus'], 'rien n\'est réglé');

		$eDocumentPurchaseOrder = $this->readDocument(['depot_vente' => FALSE] + self::HEADER_CONSIGNMENT, [
			$this->getArticleConsignment('Confiture de fraises', 2, 9.00, 'Pot 220 g', 220),
		], pdf: TRUE);

		$this->assertEquals(NULL, $eDocumentPurchaseOrder['commission'], 'seul un état de dépôt-vente porte une commission');

	}

	/**
	 * Un bon de commande chiffré garde le prix du client : il prend le catalogue pour base de prix, et
	 * garde ses montants lus pour le cas où l'utilisateur choisirait ceux du document.
	 */
	public function testPurchaseOrderKeepsTheCustomerPrice(): void {

		$eDocument = $this->readDocument(['depot_vente' => FALSE] + self::HEADER_CONSIGNMENT, [
			$this->getArticleConsignment('Confiture de fraises', 2, 9.00, 'Pot 220 g', 220),
		], pdf: TRUE);

		$cLine = $this->associate($eDocument, ['Confiture de fraises' => $this->createProduct('confiture de fraises')]);

		$this->assertEquals(Document::CATALOG, $this->getDocument($eDocument)['pricing']);
		$this->assertEquals([9.0], $cLine->makeArray(fn(Line $eLine) => $eLine['amountIncludingVat']));

		$items = $this->getItemsPreview($cLine, $this->getCustomer());

		$this->assertEquals(1.32, $items['Confiture de fraises']['price'], '0,44 kg à 3,00 €/kg');

	}

	/**
	 * La remise permanente du client ne s'applique pas à un montant lu (décidé le 2026-11-10) : un magasin
	 * dont la fiche porte sa commission en remise reçoit la vente au total de l'état, sans ligne de remise,
	 * à l'écran comme à l'import.
	 */
	public function testPrintedAmountsTakeNoCustomerDiscount(): void {

		$eCustomer = $this->createCustomer(\selling\Customer::PRIVATE, \selling\Customer::COLLECTIVE, discount: 20);

		$eDocument = $this->readConsignment($eCustomer);
		$cLine = $this->associate($eDocument, $this->createProducts());

		$eSaleOrder = ImportLib::getSaleOrder($this->eStructure, $eCustomer, $cLine);

		$this->assertEquals(0, $eSaleOrder['discountPercent'], 'l\'écran n\'annonce aucune remise');
		$this->assertEquals(44.10, $eSaleOrder['price'], 'l\'écran annonce le total de l\'état');

		$eSale = \selling\SaleLib::getById(ImportLib::import($this->getDocument($eDocument), ['deliveredAt' => self::DELIVERY])['id']);

		$this->assertEquals(0, $eSale['discountPercent'], 'la vente ne porte pas la remise de la fiche');
		$this->assertEquals(44.10, $eSale['price'], 'la vente au total de l\'état');

		$discountable = \selling\Item::model()
			->whereSale($eSale)
			->getColumn('discountable');

		$this->assertEquals([FALSE], array_values(array_unique($discountable)), 'aucun article lu ne recevra une remise posée ensuite');

	}

	/**
	 * Une ligne au prix saisi garde la remise du client à côté d'une ligne lue, qui n'en a pas : l'écran le
	 * dit article par article, avec l'écart aux montants lus, et la vente importée arrive au total que
	 * l'écran annonce.
	 */
	public function testCustomerDiscountStaysOnTheTypedPrice(): void {

		$eCustomer = $this->createCustomer(\selling\Customer::PRIVATE, \selling\Customer::COLLECTIVE, discount: 20);

		$eDocument = $this->readDocument(['total' => 13.50, 'tva' => NULL] + self::HEADER_CONSIGNMENT, [
			$this->getArticleConsignment('Confiture de fraises', 2, 9.00, 'Pot 220 g', 220),
			['contenu' => NULL, 'conditionnement' => 'Pot'] + $this->getArticleConsignment('Confiture d\'abricots', 1, 4.50, 'Pot', 0),
		], pdf: TRUE, eCustomer: $eCustomer);

		$this->associate($eDocument, [
			'Confiture de fraises' => $this->createProduct('confiture de fraises'),
			'Confiture d\'abricots' => $this->createProduct('confiture d\'abricots'),
		]);

		$this->updateLine($eDocument, 'Confiture d\'abricots', 'unitPrice', 1.5);

		$cLine = LineLib::getByDocument($eDocument);
		$eSaleOrder = ImportLib::getSaleOrder($this->eStructure, $eCustomer, $cLine);
		$items = $this->getItemsPreview($cLine, $eCustomer);

		$this->assertEquals(20, $eSaleOrder['discountPercent']);
		$this->assertFalse($items['Confiture de fraises']['discountable'], 'le montant lu n\'a pas de remise');
		$this->assertTrue($items['Confiture d\'abricots']['discountable'], '1 kg au prix saisi, remisé');
		$this->assertEquals(10.20, $eSaleOrder['price'], '9,00 € lus et 1,50 € remisés de 20 %');
		$this->assertEquals(-3.30, $eSaleOrder['priceReadGap'], '1,20 € au lieu des 4,50 € lus');

		$eSale = \selling\SaleLib::getById(ImportLib::import($this->getDocument($eDocument), ['deliveredAt' => self::DELIVERY])['id']);

		$this->assertEquals(20, $eSale['discountPercent']);
		$this->assertEquals($eSaleOrder['price'], $eSale['price'], 'la vente importée au total que l\'écran annonce');

		$cItem = \selling\Item::model()
			->select(['name', 'discountable', 'price', 'netPriceIncludingVat'])
			->whereSale($eSale)
			->getCollection(index: 'name');

		$this->assertEquals([FALSE, 9.00], [$cItem['confiture de fraises']['discountable'], $cItem['confiture de fraises']['netPriceIncludingVat']], 'l\'article lu, sans remise');
		$this->assertEquals([TRUE, 1.20], [$cItem['confiture d\'abricots']['discountable'], $cItem['confiture d\'abricots']['netPriceIncludingVat']], 'l\'article au prix du client, remisé');

	}

	/**
	 * La mention « Pas de remise » de chaque article suit la remise de la vente : le geste qui la fait
	 * apparaître rend tout le tableau, les autres le seul article touché.
	 */
	public function testDiscountChangeFollowsTheTypedLine(): void {

		$eCustomer = $this->createCustomer(\selling\Customer::PRIVATE, \selling\Customer::COLLECTIVE, discount: 20);

		$eDocument = $this->readDocument(['total' => 13.50, 'tva' => NULL] + self::HEADER_CONSIGNMENT, [
			$this->getArticleConsignment('Confiture de fraises', 2, 9.00, 'Pot 220 g', 220),
			['contenu' => NULL, 'conditionnement' => 'Pot'] + $this->getArticleConsignment('Confiture d\'abricots', 1, 4.50, 'Pot', 0),
		], pdf: TRUE, eCustomer: $eCustomer);

		$this->associate($eDocument, [
			'Confiture de fraises' => $this->createProduct('confiture de fraises'),
			'Confiture d\'abricots' => $this->createProduct('confiture d\'abricots'),
		]);

		$isDiscountChanged = function(string $label, string $property, float $value) use($eDocument): bool {

			$eLineBefore = LineLib::getByDocument($eDocument)->find(fn(Line $eLine) => $eLine['label'] === $label, limit: 1);
			$eLineBefore['document'] = DocumentLib::getById($eLineBefore['document']);

			$this->updateLine($eDocument, $label, $property, $value);

			$eDocumentRead = $this->getDocument($eDocument);
			$eDocumentRead['customer'] = \selling\CustomerLib::getById($eDocumentRead['customer']);

			DocumentLib::fillRead($eDocumentRead, $this->eStructure, LineLib::getByDocument($eDocumentRead));

			return ImportLib::isDiscountChanged($this->eStructure, $eDocumentRead, $eLineBefore);

		};

		$this->assertTrue($isDiscountChanged('Confiture d\'abricots', 'unitPrice', 1.5), 'le premier prix saisi fait apparaître la remise');
		$this->assertFalse($isDiscountChanged('Confiture d\'abricots', 'unitPrice', 2.0), 'un second prix sur la même ligne la garde');
		$this->assertFalse($isDiscountChanged('Confiture de fraises', 'quantitySale', 1.0), 'une ligne lue ne décide pas de la remise quand une autre est remisable');

	}

	private function readConsignment(\selling\Customer $eCustomer = new \selling\Customer()): Document {

		return $this->readDocument(self::HEADER_CONSIGNMENT, [
			$this->getArticleConsignment('Confiture de fraises', 2, 9.00, 'Pot 220 g', 220),
			$this->getArticleConsignment('Confiture d\'abricots', 1, 4.50, 'Pot 220 g', 220),
			$this->getArticleConsignment('Miel de fleurs', 2, 14.40, 'Pot 500 g', 500),
			$this->getArticleConsignment('Pesto d\'ail des ours', 3, 9.60, 'Pot 90 g', 90),
			$this->getArticleConsignment('Chutney de tomates', 1, 3.30, 'Pot 200 g', 200),
			$this->getArticleConsignment('Pâte de coings', 1, 3.30, 'Barquette 200 g', 200),
		], pdf: TRUE, eCustomer: $eCustomer);

	}

	/** Les articles que la vente aurait à l'import, comme l'écran de vérification les montre, par libellé de ligne. */
	private function getItemsPreview(\Collection $cLine, \selling\Customer $eCustomer): array {

		$eSale = ImportLib::getSaleOrder($this->eStructure, $eCustomer, $cLine);

		$items = [];

		foreach($cLine as $eLine) {
			if($eSale['cItem']->offsetExists($eLine['id'])) {
				$items[$eLine['label']] = $eSale['cItem'][$eLine['id']];
			}
		}

		return $items;

	}

	private function updateLine(Document $eDocument, string $label, string $property, float $value): void {

		$eLine = LineLib::getByDocument($eDocument)->find(fn(Line $eLine) => $eLine['label'] === $label, limit: 1);
		$eLine['document'] = DocumentLib::getById($eLine['document']);

		$fw = new \FailWatch();
		$eLine->build([$property], [$property => (string)$value], new \PropertyList('update'));

		$this->assertTrue($fw->ok(), (string)$fw);

		LineLib::updateSale($eLine, new \product\Product());

	}

	private function getArticleConsignment(string $label, float $quantity, float $amount, string $packaging, float $grams): array {

		return [
			'numero' => '',
			'libelle' => $label,
			'quantite' => $quantity,
			'unite' => NULL,
			'pieces' => NULL,
			'passages' => NULL,
			'montant' => $amount,
			'montant_ht' => NULL,
			'tva' => NULL,
			'taux' => 5.5,
			'conditionnement' => $packaging,
			'contenu' => ['quantite' => $grams, 'unite' => 'g'],
			'photo' => 1,
		];

	}

	/** Une ligne d'un état qui imprime le hors taxes et le TTC de la vente, et le code « 3 » dans sa colonne TVA. */
	private function getArticleStatement(string $label, float $quantity, ?string $unit, float $amountExcludingVat, float $amountIncludingVat): array {

		return [
			'numero' => '',
			'libelle' => $label,
			'quantite' => $quantity,
			'unite' => $unit,
			'pieces' => NULL,
			'passages' => NULL,
			'montant' => $amountIncludingVat,
			'montant_ht' => $amountExcludingVat,
			'tva' => NULL,
			'taux' => 3,
			'conditionnement' => NULL,
			'contenu' => NULL,
			'photo' => 1,
		];

	}

	private function createProducts(): array {

		return [
			'Confiture de fraises' => $this->createProduct('confiture de fraises'),
			'Confiture d\'abricots' => $this->createProduct('confiture d\'abricots'),
			'Miel de fleurs' => $this->createProduct('miel de fleurs'),
			'Pesto d\'ail des ours' => $this->createProduct('pesto d\'ail des ours'),
			'Chutney de tomates' => $this->createProduct('chutney de tomates'),
			'Pâte de coings' => $this->createProduct('pâte de coings'),
		];

	}

}
?>
