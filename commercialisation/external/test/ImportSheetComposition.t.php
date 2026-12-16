<?php
namespace external;

/**
 * Un bon de commande et une feuille AmapJ commandent aussi des paniers composés (décidé le 2026-12-01) :
 * la ligne d'un panier reçoit le produit composé, et chaque vente, celle de la feuille, celle de chaque
 * adhérent ou celle du bon de commande, porte la composition du panier à sa date et ses ingrédients
 * (`ItemLib::createIngredients()`). Sans composition à cette date, l'import se refuse avant d'écrire. Un
 * ticket de balance garde l'exclusion, même quand une feuille a retenu un panier au même libellé.
 *
 * La feuille est écrite par le test (`\util\XlsBookTest`), comme dans `ImportSheet.t.php` : une AMAP au
 * nom unique, un panier et des oeufs, deux adhérents fictifs au nom suffixé au hasard.
 *
 * Lancement : dev/test package=external file=ImportSheetComposition
 */
class ImportSheetCompositionTest extends ImportFixtureTest {

	const DELIVERY = '2026-10-15';

	const BASKET = 'Panier à 20 €';

	private string $suffix;

	public function setUp(): void {

		parent::setUp();

		$this->setClock(self::NOW);

		$this->suffix = substr(uniqid(), -6);

	}

	public function testOrderAcceptsTheComposition(): void {

		$eProductBasket = $this->createComposition('Panier du décor', 18.0, '2026-10-01');

		$eDocumentOrder = new Document(['type' => Document::ORDER]);
		$eDocumentBalance = new Document(['type' => Document::BALANCE]);

		$this->assertTrue($eDocumentOrder->acceptProfile(\product\Product::COMPOSITION), 'un bon de commande et une feuille reçoivent un produit composé');
		$this->assertFalse($eDocumentOrder->acceptProfile(\product\Product::SERVICE), 'pas de service sur une commande');
		$this->assertFalse($eDocumentOrder->acceptProfile(\product\Product::SHIPPING), 'pas de frais de livraison sur une commande, dont la vente n\'a pas de livraison');
		$this->assertFalse($eDocumentBalance->acceptProfile(\product\Product::COMPOSITION), 'pas de produit composé sur un ticket de balance');

		$this->assertTrue(MappingLib::getProducts($this->eStructure, $eDocumentOrder)->offsetExists($eProductBasket['id']), 'le panier dans la gamme d\'une commande');
		$this->assertFalse(MappingLib::getProducts($this->eStructure, $eDocumentBalance)->offsetExists($eProductBasket['id']), 'pas de panier dans la gamme d\'un ticket de balance');

		$eDocumentSheet = $this->depositSheet();
		$eLine = LineLib::getByDocument($eDocumentSheet)->find(fn(Line $eLine) => $eLine['label'] === self::BASKET)->first();

		// Le panier se cherche par son numéro : l'index plein texte de MySQL ne voit pas les lignes que la
		// transaction de la méthode n'a pas encore validées
		$this->assertTrue(in_array($eProductBasket['id'], MappingLib::getFromQuery($this->eStructure, $eLine, '#'.$eProductBasket['id'])->getIds(), TRUE), 'la recherche d\'une ligne de feuille rend le panier');

		$fw = new \FailWatch();

		$eLine->build(['product'], ['product' => $eProductBasket['id']]);

		$this->assertTrue($fw->ok(), 'le panier posté sur une ligne de feuille : '.$fw);

	}

	public function testImportsTheBasketByMember(): void {

		$eProductBasket = $this->createComposition('Panier du décor', 18.0, '2026-10-01');

		$eDocumentSheet = $this->depositSheet();
		$this->associateSheet($eDocumentSheet, $eProductBasket);

		$cSale = ImportLib::importSheet($this->getDocument($eDocumentSheet));

		$this->assertEquals(2, $cSale->count(), 'une vente par adhérent');

		foreach($cSale as $eSale) {
			$this->assertBasket($eSale, $eProductBasket);
		}

		$this->assertEquals(Document::IMPORTED, $this->getDocument($eDocumentSheet)['status']);

	}

	public function testImportsTheBasketForTheSheet(): void {

		$eProductBasket = $this->createComposition('Panier du décor', 18.0, '2026-10-01');

		$eDocumentSheet = $this->depositSheet();

		SheetLib::updateMode($eDocumentSheet, SheetMapping::AMAP);

		$this->associateSheet($eDocumentSheet, $eProductBasket);

		$eSale = ImportLib::import($this->getDocument($eDocumentSheet), ['deliveredAt' => self::DELIVERY]);

		$this->assertBasket($eSale, $eProductBasket);

	}

	public function testImportsTheBasketOfAnOrder(): void {

		$eProductBasket = $this->createComposition('Panier du décor', 18.0, '2026-10-01');

		$eDocumentOrder = $this->readDocument([
			'type' => 'commande',
			'nature' => 'vente',
			'date_livraison' => self::DELIVERY,
			'total' => NULL,
			'tva' => NULL,
			'especes' => NULL,
			'hors_especes' => NULL,
		], [
			['quantite' => 2, 'montant' => NULL, 'tva' => NULL, 'taux' => NULL] + $this->getArticle(self::BASKET, 0.0, NULL),
		], pdf: TRUE);

		$this->assertEquals(Document::ORDER, $eDocumentOrder['type']);

		$this->associate($eDocumentOrder, [self::BASKET => $eProductBasket]);

		$eSale = ImportLib::import($this->getDocument($eDocumentOrder), ['deliveredAt' => self::DELIVERY]);

		$this->assertBasket($eSale, $eProductBasket);

	}

	public function testRefusesTheBasketWithoutComposition(): void {

		$eProductBasket = $this->createComposition('Panier du décor', 18.0, '2026-10-20');

		$eDocumentSheet = $this->depositSheet();
		$this->associateSheet($eDocumentSheet, $eProductBasket);

		$sales = \selling\Sale::model()->whereStructure($this->eStructure)->count();

		$fw = new \FailWatch();

		try {
			ImportLib::importSheet($this->getDocument($eDocumentSheet));
			$this->assertTrue(FALSE, 'l\'import d\'un panier sans composition à la date de la feuille est refusé');
		} catch(\FailAction) {
		}

		$this->assertTrue($fw->has('Document::composition'), (string)$fw);
		$this->assertEquals(Document::READ, $this->getDocument($eDocumentSheet)['status'], 'la feuille reste à importer');
		$this->assertEquals($sales, \selling\Sale::model()->whereStructure($this->eStructure)->count(), 'aucune vente');

	}

	public function testRefusesTheBasketWithoutCompositionForTheSheet(): void {

		$eProductBasket = $this->createComposition('Panier du décor', 18.0, '2026-10-20');

		$eDocumentSheet = $this->depositSheet();

		SheetLib::updateMode($eDocumentSheet, SheetMapping::AMAP);

		$this->associateSheet($eDocumentSheet, $eProductBasket);

		$fw = new \FailWatch();

		try {
			ImportLib::import($this->getDocument($eDocumentSheet), ['deliveredAt' => self::DELIVERY]);
			$this->assertTrue(FALSE, 'l\'import en une vente d\'un panier sans composition à la date de vente est refusé');
		} catch(\FailAction) {
		}

		$this->assertTrue($fw->has('Document::composition'), (string)$fw);
		$this->assertEquals(Document::READ, $this->getDocument($eDocumentSheet)['status'], 'la feuille reste à importer');

	}

	/**
	 * Le panier retenu sur une feuille importée revient sur la feuille suivante, et jamais sur la ligne du
	 * même libellé d'un ticket de balance.
	 */
	public function testKeepsTheBasketForTheNextSheet(): void {

		$eProductBasket = $this->createComposition('Panier du décor', 18.0, '2026-10-01');

		$eDocumentSheet = $this->depositSheet();
		$this->associateSheet($eDocumentSheet, $eProductBasket);

		ImportLib::importSheet($this->getDocument($eDocumentSheet));

		$this->suffix = substr(uniqid(), -6);

		$eLineNext = LineLib::getByDocument($this->depositSheet())->find(fn(Line $eLine) => $eLine['label'] === self::BASKET)->first();

		$this->assertTrue($eLineNext['product']->is($eProductBasket), 'la feuille suivante retrouve le panier');

		$eDocumentBalance = $this->readDocument(['total' => 20.00, 'tva' => 1.04, 'especes' => 20.00], [
			$this->getArticle(self::BASKET, 20.00, 5.5, 1.04),
		]);

		$this->assertTrue(LineLib::getByDocument($eDocumentBalance)->first()['product']->empty(), 'la ligne du ticket de balance reste à associer');

	}

	// Un seul article pour le panier, qui porte la composition de la date de vente et ses ingrédients
	private function assertBasket(\selling\Sale $eSale, \product\Product $eProductBasket): void {

		$cItem = \selling\Item::model()
			->select(['id', 'composition'])
			->whereSale($eSale)
			->whereProduct($eProductBasket)
			->getCollection();

		$this->assertEquals(1, $cItem->count(), 'un article pour le panier, vente #'.$eSale['id']);

		$eItem = $cItem->first();

		$this->assertTrue($eItem['composition']->notEmpty(), 'l\'article porte la composition de la date de vente');
		$this->assertTrue(\selling\Item::model()->whereIngredientOf($eItem)->count() > 0, 'les ingrédients de la composition sont créés');

	}

	private function depositSheet(): Document {

		$amap = 'AMAP des Platanes '.$this->suffix;

		$rows = [
			0 => [0 => $amap.' - Feuille de distribution producteur du 15 octobre 2026'],
			1 => [0 => 'Contrat légumes'],
			2 => [0 => 'Producteur'],
			3 => [0 => 'Extrait le 10/10/2026 02:47:43'],
			5 => [0 => 'Nom', 1 => 'Prénom', 2 => 'Montant total', 3 => '15/10/2026'],
			6 => [3 => self::BASKET, 4 => 'Oeufs'],
			7 => [3 => 20.0, 4 => 3.5],
			8 => [3 => 'Panier de légumes modifiable', 4 => 'Boîte de six'],
			9 => [0 => 'Cumul', 2 => 63.5, 3 => 3.0, 4 => 1.0],
			11 => [0 => 'Martin-'.$this->suffix, 1 => 'Jeanne', 2 => 23.5, 3 => 1.0, 4 => 1.0],
			12 => [0 => 'Durand-'.$this->suffix, 1 => 'Pierre', 2 => 40.0, 3 => 2.0],
		];

		$eDocument = new Document(['customer' => $this->getCustomer()]);

		DocumentLib::create($eDocument, new \Collection([FileLib::build(\util\XlsBookTest::getBook($rows), 0)]));

		$this->read($eDocument, fn() => throw new \Exception('Une feuille AmapJ ne part pas à la lecture'));

		return $this->getDocument($eDocument);

	}

	private function associateSheet(Document $eDocumentSheet, \product\Product $eProductBasket): void {

		$this->associate($eDocumentSheet, [
			self::BASKET => $eProductBasket,
			'Oeufs' => $this->createProduct('Oeufs', 'one', privatePrice: 3.0),
		]);

	}

}
?>
