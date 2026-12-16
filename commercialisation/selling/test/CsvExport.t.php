<?php
namespace selling;

/**
 * Photographie du comportement actuel des exports CSV des ventes, des articles
 * et des factures (commercialisation/selling/page/csv.p.php) et de l'import CSV
 * des prix (produit, catalogue, client, groupe).
 *
 * Les exports étaient comparés à un recomptage SQL des données réelles de la structure : le test
 * réécrivait la requête du Lib et en vérifiait le nombre de lignes, ce qui passait au vert quelle
 * que soit la valeur des colonnes exportées et tombait au rouge dès qu'un rechargement de la base
 * déplaçait une vente. Chaque cas pose désormais ses ventes sur une année révolue que la structure
 * n'a jamais servie, et l'export de cette année ne contient qu'elles : le nombre de lignes est
 * connu d'avance et chaque colonne se vérifie.
 *
 * L'upload lit $_FILES et n'est pas joué : le test convertit les lignes et les
 * dépose dans Redis comme main\CsvLib::upload().
 *
 * Écrit sur l'existant avant le chantier variantes-de-produits, à rejouer avant
 * chaque lot.
 *
 * Isolation : une transaction par méthode, annulée en tearDown() ; Redis n'est
 * pas transactionnel, chaque cas finit par resetPrices(). Aucun rollBack() sur
 * les chemins joués (CsvLib::importCustomers(), Csv.l.php:202, n'est pas appelé).
 *
 * Lancement : dev/test package=selling file=CsvExport
 */
class CsvExportTest extends \catalog\CatalogFixtureTest {

	/**
	 * L'année sur laquelle chaque export est mesuré.
	 *
	 * Elle est antérieure à l'existence du produit, donc aucune vente ne peut l'atteindre autrement
	 * que par ce fichier, et elle est révolue, donc aucune horloge ne la périme. Une année courante
	 * ferait dépendre le compte de ce que la structure a vendu le jour du lancement.
	 */
	private const YEAR = 2012;

	protected function getTransactionModel(): \ModuleModel {
		return new ItemModel();
	}

	public function tearDown(): void {

		CsvLib::resetPrices($this->eStructure);

		parent::tearDown();

	}

	/** La date de livraison des ventes du cas, dans l'année morte. */
	private function getDeliveredAt(int $day = 1): string {
		return self::YEAR.'-06-'.str_pad((string)$day, 2, '0', STR_PAD_LEFT);
	}

	/**
	 * Une vente livrée de l'année morte, avec ses articles.
	 *
	 * `SaleLib::create()` ne date pas la vente du jour : `deliveredAt` est porté par l'appelant, et
	 * c'est cette date que l'article recopie et que l'export filtre.
	 */
	private function createSaleDelivered(Customer $eCustomer, array $items, int $day = 1): Sale {

		$eSale = $this->createSale($eCustomer, ['deliveredAt' => $this->getDeliveredAt($day)]);

		foreach($items as [$eProduct, $number, $unitPrice]) {
			$this->createItem($eSale, $eProduct, number: $number, unitPrice: $unitPrice);
		}

		return SaleLib::getById($eSale['id']);

	}

	/**
	 * L'année de travail est-elle bien vide pour cette structure ?
	 *
	 * Ce n'est pas une lecture de l'existant dont le test dépendrait, c'est l'inverse : la preuve
	 * que ce qu'il comptera ensuite vient de lui seul. Si la structure de dev finissait par porter
	 * une vente de cette année, le fichier le dirait au lieu de compter faux.
	 */
	private function assertYearIsEmpty(): bool {

		return $this->assertEquals(
			0,
			Sale::model()
				->whereStructure($this->eStructure)
				->where('EXTRACT(YEAR FROM deliveredAt) = '.self::YEAR)
				->count(),
			'aucune vente de la structure en '.self::YEAR.' avant que le test ne pose les siennes'
		);

	}

	/** Export des articles : une ligne par article livré de l'année, référence et unité du produit. */
	public function testExportItems(): void {

		if($this->assertYearIsEmpty() === FALSE) {
			return;
		}

		// Le cas porte sur la colonne exportée, pas sur la configuration comptable de la structure :
		// les deux comptes se posent sur le produit, après sa création, qui les dériverait de cette
		// configuration (`ProductLib::create()`) et n'en trouve aucune sur le décor.
		$accountPro = '70111';
		$accountPrivate = '70112';

		$eProductAccounted = $this->createProduct('Courgette comptée');

		$eProductAccounted['proAccountNumber'] = $accountPro;
		$eProductAccounted['privateAccountNumber'] = $accountPrivate;

		\product\ProductLib::update($eProductAccounted, ['privateAccountNumber', 'proAccountNumber']);

		$eProductReloaded = \product\ProductLib::getById($eProductAccounted['id']);

		$this->assertEquals([$accountPro, $accountPrivate], [$eProductReloaded['proAccountNumber'], $eProductReloaded['privateAccountNumber']], 'le produit porte ses deux comptes');

		$eProductWithout = $this->createProduct('Courgette sans compte');

		$eProductWithout['privateAccountNumber'] = NULL;
		$eProductWithout['proAccountNumber'] = NULL;

		\product\ProductLib::update($eProductWithout, ['privateAccountNumber', 'proAccountNumber']);

		$eSalePro = $this->createSaleDelivered($this->getCustomerPro(), [[$eProductAccounted, 3.0, 1.9]]);
		$eSalePrivate = $this->createSaleDelivered($this->getCustomer(), [[$eProductAccounted, 2.0, 2.7], [$eProductWithout, 1.0, 3.0]]);

		$export = AnalyzeLib::getExportItems($this->eStructure, self::YEAR);
		$header = new AnalyzeUi()->getExportItemsHeader($this->eStructure);

		$this->assertEquals(3, count($export), 'les trois articles posés, et eux seuls');
		$this->assertEquals(count($header), count($export[0]));
		$this->assertTrue(in_array('product_account', $header), 'la structure '.static::STRUCTURE.' tient une comptabilité');

		$saleId = array_search('sale_id', $header);
		$itemId = array_search('item_id', $header);
		$productId = array_search('product_id', $header);
		$unit = array_search('unit', $header);
		$account = array_search('product_account', $header);
		$type = array_search('type', $header);

		// Le compte suit le type de la vente, pas celui du produit
		$row = array_find($export, fn($row) => $row[$productId] === $eProductAccounted['id'] and $row[$type] === CustomerUi::getType(new Sale(['type' => Customer::PRO])));
		$this->assertTrue($row !== NULL, 'la vente professionnelle ressort');
		$this->assertEquals($eSalePro['document'], $row[$saleId]);
		$this->assertEquals('kg', $row[$unit]);
		$this->assertEquals(\account\AccountLabelLib::pad($accountPro), $row[$account]);

		$row = array_find($export, fn($row) => $row[$productId] === $eProductAccounted['id'] and $row[$type] === CustomerUi::getType(new Sale(['type' => Customer::PRIVATE])));
		$this->assertTrue($row !== NULL, 'la vente au particulier ressort');
		$this->assertEquals($eSalePrivate['document'], $row[$saleId]);
		$this->assertEquals(\account\AccountLabelLib::pad($accountPrivate), $row[$account]);

		// Un article sans compte propre, sur un produit sans aucun compte, laisse la colonne vide
		$eItemWithout = Item::model()
			->select(['id'])
			->whereSale($eSalePrivate)
			->whereProduct($eProductWithout)
			->get();

		$row = array_find($export, fn($row) => $row[$itemId] === $eItemWithout['id']);
		$this->assertTrue($row !== NULL);
		$this->assertEquals('', $row[$account]);

	}

	/** Export des ventes : une ligne par vente livrée de l'année. */
	public function testExportSales(): void {

		if($this->assertYearIsEmpty() === FALSE) {
			return;
		}

		$eSaleFirst = $this->createSaleDelivered($this->getCustomer(), [[$this->getProduct(), 2.0, 2.7]]);
		$eSaleSecond = $this->createSaleDelivered($this->getCustomerPro(), [[$this->getProduct(), 5.0, 1.9]], day: 2);

		$export = AnalyzeLib::getExportSales($this->eStructure, self::YEAR);
		$header = new AnalyzeUi()->getExportSalesHeader($this->eStructure);

		$this->assertEquals(2, count($export), 'les deux ventes posées, et elles seules');
		$this->assertEquals(count($header), count($export[0]));
		$this->assertEquals(['sale_id', 'invoice_id', 'customer_name', 'type', 'delivery_date', 'items', 'shop', 'payment_method', 'amount_excluding_vat', 'vat', 'amount_including_vat'], $header);

		$this->assertEquals([$eSaleFirst['document'], $eSaleSecond['document']], array_column($export, array_search('sale_id', $header)));
		$this->assertEquals(['01/06/'.self::YEAR, '02/06/'.self::YEAR], array_column($export, array_search('delivery_date', $header)));

	}

	/** Export des factures : une ligne par facture générée de l'année, colonnes de TVA par taux rencontré. */
	public function testExportInvoices(): void {

		if($this->assertYearIsEmpty() === FALSE) {
			return;
		}

		$eSale = $this->createSaleDelivered($this->getCustomer(), [[$this->getProduct(), 2.0, 2.7]]);
		$eInvoice = $this->createInvoiceGenerated($eSale);

		[$export, $vatRates] = AnalyzeLib::getExportInvoices($this->eStructure, self::YEAR);
		$header = new AnalyzeUi()->getExportInvoicesHeader($this->eStructure, $vatRates);

		$this->assertEquals(1, count($export), 'la facture posée, et elle seule');
		$this->assertEquals(count($header), count($export[0]));
		$this->assertEquals($eInvoice['number'], $export[0][0]);

		$this->assertEquals([$this->getVatRate()], $vatRates, 'le seul taux rencontré est celui du produit du décor');

		foreach($vatRates as $vatRate) {
			$this->assertTrue(is_float($vatRate), json_encode($vatRates));
		}

	}

	/** Export des articles d'un lot de ventes (bons de livraison CSV) : référence et unité. */
	public function testExportItemsBySales(): void {

		if($this->assertYearIsEmpty() === FALSE) {
			return;
		}

		$this->createSaleDelivered($this->getCustomer(), [[$this->getProduct(), 2.0, 2.7], [$this->getProductOther(), 1.0, 4.0]]);
		$this->createSaleDelivered($this->getCustomerPro(), [[$this->getProduct(), 5.0, 1.9]]);

		$cSale = SaleLib::getByDeliveredDay($this->eStructure, $this->getDeliveredAt());
		SaleLib::fillForExport($cSale);

		$this->assertEquals(2, $cSale->count(), 'les deux ventes du jour posé');

		$export = CsvLib::getExportItemsBySales($cSale, hasVat: TRUE);

		$this->assertEquals(3, count($export), 'un article par ligne des deux ventes');
		$this->assertEquals(11, count($export[0]), 'document, client, date, point, nom, référence, quantité, unité, prix HT, TVA, prix TTC');

	}

	/** Import des prix : produit (avec remise), offre de catalogue, client et groupe, par référence. */
	public function testImportPrices(): void {

		$eProduct = $this->createProductWithReference('Import prix', 'PRIX-01');
		$eProductPro = $this->createProductWithReference('Import prix pro', 'PRIX-02', private: FALSE);

		$eCustomer = $this->getCustomer();
		$eCustomerGroup = $this->getCustomerGroup();

		$eCatalog = new \catalog\Catalog(['structure' => $this->eStructure, 'name' => 'Catalogue prix '.uniqid(), 'type' => \catalog\Catalog::PRIVATE, 'availability' => \catalog\Catalog::CUSTOM]);
		\catalog\CatalogLib::create($eCatalog);
		// CatalogLib::getByStructure() passe par le cache par structure de CatalogCrud : vidé pour voir le catalogue créé
		new \ReflectionProperty(\catalog\CatalogCrud::class, 'cache')->setValue(NULL, []);

		$eOffer = new \catalog\Offer(['structure' => $this->eStructure, 'type' => \catalog\Offer::PRIVATE, 'catalog' => $eCatalog, 'product' => $eProduct, 'price' => 3.0, 'priceInitial' => NULL]);
		\catalog\OfferLib::create($eOffer);
		$this->assertEquals(\catalog\Offer::PRODUCT, \catalog\OfferLib::getById($eOffer['id'])['priceSource']);

		$this->uploadPrices([
			['PRIX-01', 'product', 'private', '3,5', '3,2'],
			['PRIX-01', 'product', 'pro', '2,4', ''],
			['PRIX-01', 'catalog', $eCatalog['name'], '2,9', ''],
			['PRIX-01', 'customer', $eCustomer['number'], '2,8', '2,5'],
			['PRIX-01', 'group', $eCustomerGroup['name'], '2,7', ''],
		]);

		$data = CsvLib::getPrices($this->eStructure);

		$this->assertEquals(0, $data['errorsCount'], json_encode($data['errorsGlobal']));
		$this->assertEquals(5, count($data['import']));
		$this->assertEquals($eProduct['id'], $data['import'][0]['formatted']['product']['id']);
		$this->assertEquals(1, count($data['import'][2]['formatted']['cOffer']));

		$this->assertTrue(CsvLib::importPrices($this->eStructure, $data['import']));

		$eProductSaved = \product\ProductLib::getById($eProduct['id']);
		$this->assertEquals(3.2, $eProductSaved['privatePrice']);
		$this->assertEquals(3.5, $eProductSaved['privatePriceInitial']);
		$this->assertEquals(2.4, $eProductSaved['proPrice']);
		$this->assertEquals(NULL, $eProductSaved['proPriceInitial']);

		$eOfferSaved = \catalog\OfferLib::getById($eOffer['id']);
		$this->assertEquals(\catalog\Offer::OFFER, $eOfferSaved['priceSource']);
		$this->assertEquals(2.9, $eOfferSaved['price']);

		$cGrid = GridLib::getByProduct($eProduct);
		$this->assertEquals(2, $cGrid->count());
		$eGridCustomer = $cGrid->find(fn($eGrid) => $eGrid['customer']->notEmpty(), limit: 1);
		$this->assertEquals($eCustomer['id'], $eGridCustomer['customer']['id']);
		$this->assertEquals(2.5, $eGridCustomer['price']);
		$this->assertEquals(2.8, $eGridCustomer['priceInitial']);
		$eGridGroup = $cGrid->find(fn($eGrid) => $eGrid['group']->notEmpty(), limit: 1);
		$this->assertEquals($eCustomerGroup['id'], $eGridGroup['group']['id']);
		$this->assertEquals(2.7, $eGridGroup['price']);

		$this->assertEquals(NULL, CsvLib::getPrices($this->eStructure), 'le fichier consommé disparaît');

		// Les refus : référence inconnue, cible manquante, particulier sur un produit pro, catalogue sans offre (avertissement)
		$this->uploadPrices([
			['INCONNUE', 'product', 'private', '1', ''],
			['PRIX-01', 'product', '', '1', ''],
			['PRIX-02', 'product', 'private', '1', ''],
			['PRIX-01', 'group', 'Groupe inconnu', '1', ''],
			['PRIX-02', 'catalog', $eCatalog['name'], '1', ''],
		]);

		$data = CsvLib::getPrices($this->eStructure);

		$this->assertEquals(['referenceError'], $data['import'][0]['errors']);
		$this->assertEquals(['privateProError'], $data['import'][1]['errors']);
		$this->assertEquals(['productPrivateIncompatible'], $data['import'][2]['errors']);
		$this->assertEquals(['groupError'], $data['import'][3]['errors']);
		$this->assertEquals([], $data['import'][4]['errors']);
		$this->assertEquals(['catalogNotFound'], $data['import'][4]['warnings']);
		$this->assertEquals(['INCONNUE'], $data['errorsGlobal']['products']);
		$this->assertEquals(4, $data['errorsCount']);

		$this->assertEquals(2.0, \product\ProductLib::getById($eProductPro['id'])['proPrice'], 'rien n\'a été écrit');

	}

	/** Le taux de TVA que porte un article du décor, celui du produit et non une valeur écrite ici. */
	private function getVatRate(): float {
		return \product\ProductSetting::getVatRate($this->eStructure, $this->getVat());
	}

	/**
	 * Une facture générée sur une vente du décor.
	 *
	 * Le produit passe par `InvoiceLib::generate()`, qui fabrique le PDF et valide sa propre
	 * transaction : dans un test elle romprait l'isolation. Les deux colonnes que l'export filtre
	 * se posent donc par le Lib, comme la fin de `generate()` le fait.
	 */
	private function createInvoiceGenerated(Sale $eSale): Invoice {

		$eInvoice = InvoiceLib::getNew($this->eStructure, Invoice::FINAL);

		$eInvoice->merge([
			'customer' => $eSale['customer'],
			'status' => Invoice::CONFIRMED,
			'cSale' => new \Collection([$eSale]),
			'sales' => [$eSale['id']],
			'date' => $eSale['deliveredAt'],
		]);

		InvoiceLib::create($eInvoice);

		$eInvoice['oldStatus'] = $eInvoice['status'];
		$eInvoice['status'] = Invoice::GENERATED;
		$eInvoice['generation'] = Invoice::SUCCESS;

		InvoiceLib::update($eInvoice, ['status', 'generation']);

		return InvoiceLib::getById($eInvoice['id']);

	}

	private function createProductWithReference(string $name, string $reference, bool $private = TRUE): \product\Product {

		return $this->createProduct($name, [
			'reference' => $reference,
			'private' => $private,
			'privatePrice' => $private ? 3.0 : NULL,
			'pro' => TRUE,
			'proPrice' => 2.0,
		]);

	}

	private function uploadPrices(array $lines): void {

		$csv = [['reference', 'type', 'target', 'price', 'price_discount']];

		foreach($lines as $line) {
			$csv[] = $line;
		}

		$import = CsvLib::convertPrices($csv);
		$this->assertTrue($import !== NULL);

		\Cache::redis()->set('import-prices-'.$this->eStructure['id'], $import);

	}

}
?>
