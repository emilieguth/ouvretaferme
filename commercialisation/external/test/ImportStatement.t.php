<?php
namespace external;

/**
 * La base de prix d'une commande ordinaire qui imprime un montant par ligne (lot base-de-calcul du
 * chantier ticket-balance, colonnes validées le 2026-11-13) : un relevé de ventes déjà faites garde les
 * prix du document, un bon de commande à livrer prend ceux du catalogue, et l'utilisateur passe de l'un
 * à l'autre avant l'import. Les producteurs, les articles et les montants sont inventés.
 *
 * Lancement : dev/test package=external file=ImportStatement
 */
class ImportStatementTest extends ImportFixtureTest {

	const DELIVERY = '2026-10-04';

	const HEADER_STATEMENT = [
		'type' => 'commande',
		'depot_vente' => FALSE,
		'releve_ventes' => TRUE,
		'nature' => 'vente',
		'rapport' => NULL,
		'balance' => NULL,
		'total' => 23.40,
		'tva' => NULL,
		'especes' => NULL,
		'hors_especes' => NULL,
		'tickets' => NULL,
		'commission' => NULL,
		'emetteur' => ['nom' => 'Les Jardins du Coteau', 'siren' => NULL, 'tva' => NULL, 'adresse' => NULL, 'email' => NULL],
	];

	public function setUp(): void {

		parent::setUp();

		$this->setClock(self::NOW);

	}

	public function testStatementKeepsTheReadAmounts(): void {

		$eDocument = $this->readStatement();

		$this->assertEquals(Document::DOCUMENT, $eDocument['pricing'], 'un relevé de ventes garde les prix du document');

		$cLine = $this->associate($eDocument, $this->createProducts());
		$items = $this->getItemsPreview($cLine, $this->getCustomer());

		$this->assertEquals(9.00, $items['Confiture de fraises']['price'], 'le montant lu, et non 0,44 kg à 3,00 €/kg');
		$this->assertEquals(14.40, $items['Miel de fleurs']['price']);
		$this->assertEquals(20.45, $items['Confiture de fraises']['unitPrice'], 'le prix au kilo tiré du montant lu, 9,00 € pour 0,44 kg');
		$this->assertEquals(3.00, $items['Confiture de fraises']['unitPriceCatalog'], 'le prix du client remplacé, que l\'écran montre');
		$this->assertFalse($items['Confiture de fraises']['isPriceCatalog']);

		$eSale = \selling\SaleLib::getById(ImportLib::import($this->getDocument($eDocument), ['deliveredAt' => self::DELIVERY])['id']);

		$this->assertEquals(23.40, $eSale['priceIncludingVat'], 'la vente au total des montants lus');

	}

	public function testPurchaseOrderTakesTheCatalog(): void {

		$eDocument = $this->readStatement(['releve_ventes' => FALSE]);

		$this->assertEquals(Document::CATALOG, $eDocument['pricing'], 'un bon de commande prend les prix du catalogue');

		$cLine = $this->associate($eDocument, $this->createProducts());

		$this->assertEquals([9.00, 14.40], array_values($cLine->getColumn('amountIncludingVat')), 'les montants lus restent sur les lignes');

		$eSale = ImportLib::getSaleOrder($this->eStructure, $this->getCustomer(), $cLine);
		$items = $this->getItems($eSale, $cLine);

		$this->assertEquals(1.32, $items['Confiture de fraises']['price'], '0,44 kg à 3,00 €/kg');
		$this->assertEquals(9.00, $items['Confiture de fraises']['priceRead'], 'le montant lu reste connu');
		$this->assertEquals(NULL, $items['Confiture de fraises']['unitPriceCatalog'], 'rien n\'est remplacé');
		$this->assertEquals(round(1.32 + 3.00 - 9.00 - 14.40, 2), $eSale['priceReadGap'], 'l\'écart aux montants lus');

	}

	/** Le choix ne touche à aucune ligne : seul le prix des articles change, dans les deux sens. */
	public function testSwitchesThePricing(): void {

		$eDocument = $this->readStatement();
		$cLine = $this->associate($eDocument, $this->createProducts());

		$this->updatePricing($eDocument, Document::CATALOG);

		$cLineCatalog = LineLib::getByDocument($this->getDocument($eDocument));

		$this->assertEquals(1.32, $this->getItemsPreview($cLineCatalog, $this->getCustomer())['Confiture de fraises']['price']);
		$this->assertEquals($cLine->makeArray(fn(Line $eLine) => $eLine['amountIncludingVat']), $cLineCatalog->makeArray(fn(Line $eLine) => $eLine['amountIncludingVat']), 'les lignes ne bougent pas');

		$this->updatePricing($eDocument, Document::DOCUMENT);

		$this->assertEquals(9.00, $this->getItemsPreview(LineLib::getByDocument($this->getDocument($eDocument)), $this->getCustomer())['Confiture de fraises']['price']);

		$fw = new \FailWatch();
		$this->getDocument($eDocument)->build(['pricing'], ['pricing' => ''], new \PropertyList('update'));

		$this->assertTrue($fw->has('Document::pricing.required'), 'le choix ne se vide pas');

		$fw = new \FailWatch();
		$this->getDocument($eDocument)->build(['pricing'], ['pricing' => 'other'], new \PropertyList('update'));

		$this->assertTrue($fw->has('Document::pricing.check'), 'une valeur hors de l\'enum est refusée');

	}

	/** Une ligne sans produit n'a pas de prix au catalogue : elle garde son montant lu sous l'un ou l'autre choix. */
	public function testFreeLineKeepsItsAmount(): void {

		$eDocument = $this->readStatement(['releve_ventes' => FALSE]);
		$this->associate($eDocument, ['Confiture de fraises' => $this->createProduct('confiture de fraises')]);

		$eLine = LineLib::getByDocument($eDocument)->find(fn(Line $eLine) => $eLine['label'] === 'Miel de fleurs', limit: 1);
		$eLine['product'] = new \product\Product();
		$eLine['free'] = TRUE;
		LineLib::update($eLine, ['product', 'free']);

		$items = $this->getItemsPreview(LineLib::getByDocument($eDocument), $this->getCustomer());

		$this->assertEquals(14.40, $items['Miel de fleurs']['price'], 'le montant lu, faute de prix au catalogue');
		$this->assertEquals(1.32, $items['Confiture de fraises']['price'], 'le catalogue pour la ligne associée');

	}

	public function testRefusesThePricingWithoutChoice(): void {

		$eDocument = $this->readStatement(['depot_vente' => TRUE, 'commission' => 1.76]);

		$this->assertEquals(NULL, $eDocument['pricing'], 'un état de dépôt-vente fait toujours le prix');
		$this->assertFalse($eDocument->acceptUpdatePricing());

		$eDocument = $this->readStatement();

		$this->assertTrue($eDocument->acceptUpdatePricing());

		$eDocument['status'] = Document::READING;

		$this->assertFalse($eDocument->acceptUpdatePricing(), 'pas pendant une relecture');

	}

	/** Une ligne sans montant garde le prix du client, et l'écran le dit. */
	public function testLineWithoutAmountTakesTheCatalog(): void {

		$eDocument = $this->readStatement([], [
			$this->getArticleStatement('Confiture de fraises', 2, 9.00, 5.5, 'Pot 220 g', 220),
			$this->getArticleStatement('Miel de fleurs', 2, NULL, NULL, 'Pot 500 g', 500),
		]);

		$this->assertEquals(Document::DOCUMENT, $eDocument['pricing']);

		$items = $this->getItemsPreview($this->associate($eDocument, $this->createProducts()), $this->getCustomer());

		$this->assertEquals(9.00, $items['Confiture de fraises']['price']);
		$this->assertEquals(3.00, $items['Miel de fleurs']['price'], '1 kg à 3,00 €/kg');
		$this->assertTrue($items['Miel de fleurs']['isPriceCatalog']);
		$this->assertEquals(NULL, $items['Miel de fleurs']['unitPriceCatalog']);

	}

	/**
	 * Un relevé lu hors taxes sans taux garde son HT dans `amountExcludingVatPrinted` : la vente d'un
	 * professionnel le prend tel quel, celle d'un particulier y ajoute la TVA du produit associé.
	 */
	public function testExcludingVatWithoutRate(): void {

		$header = ['base' => 'ht', 'total' => 22.18];
		$articles = [
			$this->getArticleStatement('Confiture de fraises', 2, 8.53, NULL, 'Pot 220 g', 220),
			$this->getArticleStatement('Miel de fleurs', 2, 13.65, NULL, 'Pot 500 g', 500),
		];

		$eCustomerPro = $this->createCustomer(\selling\Customer::PRO, NULL);
		$eDocument = $this->readStatement($header, $articles, $eCustomerPro);

		$this->assertEquals(Document::DOCUMENT, $eDocument['pricing'], 'un HT sans taux est un montant lu');

		$cLine = $this->associate($eDocument, $this->createProducts());

		$this->assertEquals([NULL, NULL], array_values($cLine->makeArray(fn(Line $eLine) => $eLine['amountIncludingVat'])), 'aucun TTC sans taux');
		$this->assertEquals([8.53, 13.65], array_values($cLine->makeArray(fn(Line $eLine) => $eLine['amountExcludingVatPrinted'])));

		LineLib::fillExcludingVat($cLine);

		$this->assertEquals([8.53, 13.65], array_values($cLine->makeArray(fn(Line $eLine) => $eLine['amountExcludingVat'])), 'le HT calculé reprend le HT imprimé');

		$items = $this->getItemsPreview($cLine, $eCustomerPro);

		$this->assertEquals(8.53, $items['Confiture de fraises']['price'], 'hors taxes pour un professionnel');
		$this->assertEquals(13.65, $items['Miel de fleurs']['price']);

		$eCustomerPrivate = $this->getCustomer();
		$eDocument = $this->readStatement($header, $articles, $eCustomerPrivate);

		$items = $this->getItemsPreview($this->associate($eDocument, $this->createProducts()), $eCustomerPrivate);

		$this->assertEquals(9.00, $items['Confiture de fraises']['price'], 'TVA du produit comprise pour un particulier');
		$this->assertEquals(14.40, $items['Miel de fleurs']['price']);

	}

	/**
	 * Corriger une ligne à taux d'un relevé qui mêle des lignes à taux et des lignes HT sans taux rejoue la
	 * répartition de la TVA sans toucher aux secondes.
	 */
	public function testCorrectsALineOfAMixedStatement(): void {

		$eDocument = $this->readStatement(['base' => 'ht', 'total' => 22.18], [
			$this->getArticleStatement('Confiture de fraises', 2, 8.53, 5.5, 'Pot 220 g', 220),
			$this->getArticleStatement('Miel de fleurs', 2, 13.65, NULL, 'Pot 500 g', 500),
		]);

		$eLine = LineLib::getByDocument($eDocument)->find(fn(Line $eLine) => $eLine['label'] === 'Confiture de fraises', limit: 1);
		$eLine['amountIncludingVat'] = 10.55;
		$eLine['vatAmount'] = NULL;
		LineLib::update($eLine, ['amountIncludingVat', 'vatAmount']);

		$cLine = LineLib::getByDocument($eDocument);
		$eLineHoney = $cLine->find(fn(Line $eLine) => $eLine['label'] === 'Miel de fleurs', limit: 1);

		$this->assertEquals(10.55, $cLine->find(fn(Line $eLine) => $eLine['label'] === 'Confiture de fraises', limit: 1)['amountIncludingVat']);
		$this->assertEquals(NULL, $eLineHoney['amountIncludingVat'], 'la ligne HT sans taux reste sans TTC');
		$this->assertEquals(NULL, $eLineHoney['vatAmount']);
		$this->assertEquals(13.65, $eLineHoney['amountExcludingVatPrinted'], 'et garde son HT');

	}

	private function readStatement(array $header = [], ?array $articles = NULL, \selling\Customer $eCustomer = new \selling\Customer()): Document {

		return $this->readDocument($header + self::HEADER_STATEMENT, $articles ?? [
			$this->getArticleStatement('Confiture de fraises', 2, 9.00, 5.5, 'Pot 220 g', 220),
			$this->getArticleStatement('Miel de fleurs', 2, 14.40, 5.5, 'Pot 500 g', 500),
		], pdf: TRUE, eCustomer: $eCustomer);

	}

	private function getArticleStatement(string $label, float $quantity, ?float $amount, ?float $rate, string $packaging, float $grams): array {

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
			'taux' => $rate,
			'conditionnement' => $packaging,
			'contenu' => ['quantite' => $grams, 'unite' => 'g'],
			'photo' => 1,
		];

	}

	private function createProducts(): array {

		return [
			'Confiture de fraises' => $this->createProduct('confiture de fraises'),
			'Miel de fleurs' => $this->createProduct('miel de fleurs'),
		];

	}

	private function updatePricing(Document $eDocument, string $pricing): void {

		$eDocumentUpdated = $this->getDocument($eDocument);

		$fw = new \FailWatch();
		$eDocumentUpdated->build(['pricing'], ['pricing' => $pricing], new \PropertyList('update'));

		$this->assertTrue($fw->ok(), (string)$fw);

		DocumentLib::update($eDocumentUpdated, ['pricing']);

	}

	/** Les articles que la vente aurait à l'import, comme l'écran de vérification les montre, par libellé de ligne. */
	private function getItemsPreview(\Collection $cLine, \selling\Customer $eCustomer): array {
		return $this->getItems(ImportLib::getSaleOrder($this->eStructure, $eCustomer, $cLine), $cLine);
	}

	private function getItems(\selling\Sale $eSale, \Collection $cLine): array {

		$items = [];

		foreach($cLine as $eLine) {
			if($eSale['cItem']->offsetExists($eLine['id'])) {
				$items[$eLine['label']] = $eSale['cItem'][$eLine['id']];
			}
		}

		return $items;

	}

}
?>
