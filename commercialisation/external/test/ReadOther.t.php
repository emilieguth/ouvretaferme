<?php
namespace external;

/**
 * Un document de vente qu'aucun des quatre formats ne relève (lot lecture générique) : la lecture le rend
 * sans type, avec la nature « vente », et la vente qu'elle propose ligne à ligne sur le catalogue de la
 * structure (`autre`). Le document devient `OTHER` et s'importe comme une commande.
 *
 * La lecture est celle du décor, qui rend le relevé et la vente proposée.
 *
 * Lancement : dev/test package=external file=ReadOther
 */
class ReadOtherTest extends ImportFixtureTest {

	const DELIVERY = '2026-10-03';

	/** La première lecture : aucun des quatre types, une vente, deux articles relevés. */
	const FIRST = [
		'type' => NULL,
		'nature' => 'vente',
		'rapport' => NULL,
		'balance' => NULL,
		'numero' => 'BL-118',
		'date_livraison' => self::DELIVERY,
		'total' => 61.50,
		'tva' => NULL,
		'especes' => NULL,
		'hors_especes' => NULL,
		'tickets' => NULL,
		'emetteur' => NULL,
		'client' => NULL,
	] + self::HEADER;

	public function setUp(): void {

		parent::setUp();

		$this->setClock(self::NOW);

	}

	/**
	 * Une correspondance l'emporte sur le produit que la lecture propose : la ligne associée prend
	 * l'unité et le taux du produit de la correspondance, et la ligne rendue sans produit n'en prend
	 * aucun.
	 */
	public function testMappingWinsOverTheProposedProduct(): void {

		$eProductCarrot = $this->createProduct('Carottes', 'kg');
		$eProductBasket = $this->createProduct('Panier', NULL, vat: 4);

		$lines = [
			$this->getLineOther('PANIER', $eProductCarrot['id'], 1, 12.00, NULL),
			$this->getLineOther('OFFERT', $eProductCarrot['id'], 1, 12.00, NULL),
		];

		$eDocumentFirst = $this->readOther(self::FIRST, $this->getOther($lines));

		$cLine = $this->associate($eDocumentFirst, ['PANIER' => $eProductBasket]);

		foreach($cLine as $eLine) {
			if($eLine['label'] === 'OFFERT') {
				$eLine['free'] = TRUE;
				LineLib::update($eLine, ['free']);
			}
		}

		MappingLib::saveByLines(LineLib::getByDocument($eDocumentFirst));

		$cLine = $this->getLines($this->readOther(self::FIRST, $this->getOther($lines)));

		$this->assertEquals($eProductBasket['id'], $cLine['PANIER']['product']['id'], 'la correspondance pose son produit');
		$this->assertTrue($cLine['PANIER']['productSuggested']->empty(), 'le produit proposé n\'est pas gardé en suggestion');
		$this->assertTrue($cLine['PANIER']['unit']->empty(), 'l\'unité du produit de la correspondance, et non celle du produit proposé');
		$this->assertEquals(20.0, $cLine['PANIER']['vatRate'], 'le taux du produit de la correspondance');

		$this->assertTrue($cLine['OFFERT']['free']);
		$this->assertTrue($cLine['OFFERT']['unit']->empty(), 'une ligne sans produit ne garde pas l\'unité du produit proposé');
		$this->assertEquals(NULL, $cLine['OFFERT']['vatRate'], 'ni son taux');
		$this->assertEquals(12.00, $cLine['OFFERT']['amountIncludingVat']);

	}

	public function testComputesAmountsFromExcludingVat(): void {

		$eProduct = $this->createProduct('Courges', 'kg');

		$eDocument = $this->readOther(self::FIRST, $this->getOther([
			$this->getLineOther('Courges', $eProduct['id'], 10, NULL, NULL, unitPrice: 2.00),
			$this->getLineOther('Article inconnu', NULL, 1, 10.00, NULL),
		], base: 'ht', total: NULL));

		$this->assertEquals(Document::EXCLUDING, $eDocument['taxes']);
		$this->assertEquals(NULL, $eDocument['amountIncludingVat'], 'un document hors taxes sans total TTC imprimé ne se contrôle pas');

		$cLine = $this->getLines($eDocument);

		$this->assertEquals(21.10, $cLine['Courges']['amountIncludingVat'], 'prix unitaire × quantité, augmenté de la TVA du produit');
		$this->assertEquals(1.10, $cLine['Courges']['vatAmount']);
		$this->assertEquals(NULL, $cLine['Article inconnu']['amountIncludingVat'], 'hors taxes, sans aucun taux, aucun montant TTC ne se calcule');

	}

	public function testKeepsThePrintedTotalOfAnExcludingVatDocument(): void {

		$eProduct = $this->createProduct('Courges', 'kg');

		$eDocument = $this->readOther(self::FIRST, $this->getOther([
			$this->getLineOther('Courges', $eProduct['id'], 10, 20.00, 5.5),
		], base: 'ht', total: 21.10, vat: 1.10));

		$this->assertEquals(Document::EXCLUDING, $eDocument['taxes']);
		$this->assertEquals(21.10, $eDocument['amountIncludingVat'], 'le total TTC imprimé d\'un document hors taxes se garde');
		$this->assertEquals(1.10, $eDocument['vat']);

	}

	public function testPurchaseIsRefused(): void {

		$siren = $this->getSiren();

		$eDocument = $this->readOther(['client' => $this->getParty('Structure acheteuse', $siren)] + self::FIRST, $this->getOther([
			$this->getLineOther('Carottes', NULL, 1, 5.00, NULL),
		]));

		$this->assertEquals(Document::OTHER, $eDocument['type']);
		$this->assertEquals(Document::REFUSED, $eDocument['status']);
		$this->assertEquals(Document::PURCHASE, $eDocument['refusal']);
		$this->assertEquals(0, LineLib::getByDocument($eDocument)->count());

	}

	/**
	 * Une ligne sans produit qui porte un montant (frais, remise) s'importe en article sans produit une
	 * fois dite « sans produit » ; la vente retombe sur la somme des lignes.
	 */
	public function testImportsAsAnOrderWithFreeLines(): void {

		$eProduct = $this->createProduct('Carottes', 'kg');

		$eDocument = $this->readOther(self::FIRST, $this->getOther([
			$this->getLineOther('CAROTTES VRAC', $eProduct['id'], 4.5, 13.50, NULL),
			$this->getLineOther('Frais de livraison', NULL, NULL, 5.00, 20),
			$this->getLineOther('Remise fidélité', NULL, NULL, -1.00, 20),
		], total: 17.50));

		$this->associate($eDocument, ['CAROTTES VRAC' => $eProduct]);

		foreach(LineLib::getByDocument($eDocument) as $eLine) {
			if($eLine['product']->empty()) {
				$eLine['free'] = TRUE;
				LineLib::update($eLine, ['free']);
			}
		}

		$eSale = ImportLib::import($this->getDocument($eDocument), ['deliveredAt' => self::DELIVERY]);

		$items = $this->getSaleItems($eSale);

		$this->assertEquals(['Carottes', 'Frais de livraison', 'Remise fidélité'], array_keys($items));
		$this->assertTrue($items['Frais de livraison']['product']->empty());
		$this->assertEquals(5.00, $items['Frais de livraison']['price']);
		$this->assertEquals(20.0, $items['Frais de livraison']['vatRate']);
		$this->assertEquals(-1.00, $items['Remise fidélité']['price']);
		$this->assertEquals(13.50, $items['Carottes']['price']);

		$this->assertEquals(17.50, \selling\SaleLib::getById($eSale['id'])['priceIncludingVat']);

	}

	/**
	 * Une ligne sans produit dont la TVA n'est pas imprimée n'a aucun taux : l'import la nomme, et elle
	 * se corrige dans le panneau d'une ligne de ticket, ouvert à la ligne de commande qui porte un montant.
	 */
	public function testFreeLineWithoutRateIsCorrectedInItsPanel(): void {

		$eDocument = $this->readOther(self::FIRST, $this->getOther([
			$this->getLineOther('Participation', NULL, 1, 6.00, NULL),
			$this->getLineOther('Article sans prix', NULL, 1, NULL, NULL),
		], total: 6.00));

		$cLine = $this->getLines($eDocument);

		$this->assertTrue($cLine['Participation']->acceptUpdateLine(), 'une ligne de commande qui porte un montant lu se corrige dans son panneau');
		$this->assertFalse($cLine['Article sans prix']->acceptUpdateLine(), 'sans montant, la ligne reste une ligne de commande');

		$eLine = $cLine['Participation'];
		$eLine['free'] = TRUE;
		LineLib::update($eLine, ['free']);

		$fw = new \FailWatch();

		try {
			LineLib::delete($cLine['Article sans prix']);
			ImportLib::import($this->getDocument($eDocument), ['deliveredAt' => self::DELIVERY]);
		} catch(\FailAction) {
		}

		$this->assertTrue($fw->has('Document::rateMissing'), (string)$fw);
		$this->assertFalse($fw->has('Document::rate'), 'le message d\'une ligne de ticket ne vaut pas pour une ligne sans taux');

		$eLine = LineLib::getByDocument($eDocument)->first();
		$eLine['document'] = DocumentLib::getById($eLine['document']);

		$fw = new \FailWatch();

		$eLine->build(LineLib::getPropertiesUpdate(), [
			'label' => 'Participation',
			'quantity' => '1',
			'amountIncludingVat' => '6.00',
			'vatAmount' => '1.00',
		], new \PropertyList('update'));

		$this->assertTrue($fw->ok(), (string)$fw);

		LineLib::update($eLine, LineLib::getPropertiesUpdate());

		$eSale = ImportLib::import($this->getDocument($eDocument), ['deliveredAt' => self::DELIVERY]);

		$items = $this->getSaleItems($eSale);

		$this->assertEquals(6.00, $items['Participation']['price']);
		$this->assertEquals(20.0, $items['Participation']['vatRate'], 'la TVA saisie donne le taux');

	}

	/**
	 * Le produit que la lecture propose s'affiche en suggestion et ne bloque pas l'import, qui le pose sur
	 * la ligne. La correspondance ne s'apprend qu'à l'import. Le libellé ne nomme pas le produit : seule
	 * la lecture peut le proposer.
	 */
	public function testSuggestsTheProposedProduct(): void {

		$eProduct = $this->createProduct('Carottes', 'kg');

		$eDocument = $this->readOther(self::FIRST, $this->getOther([
			$this->getLineOther('LOT PRIMEUR', $eProduct['id'], 4.5, 13.50, NULL),
		], total: 13.50));

		$eDocument = $this->fillRead($eDocument);
		$eLine = $eDocument['cLine']->first();

		$this->assertTrue($eLine['product']->empty());
		$this->assertEquals($eProduct['id'], $eDocument['control']['suggestions'][$eLine['position']]['id'], 'le produit proposé est la suggestion de la ligne');
		$this->assertEquals(1, $eDocument['states']['suggested'], 'la ligne se range parmi les suggestions');
		$this->assertEquals([], $eDocument['control']['open'], 'une suggestion ne laisse aucune ligne à associer');
		$this->assertTrue($eDocument['control']['ready']);
		$this->assertEquals(0, Mapping::model()->whereLabel('LOT PRIMEUR')->count(), 'aucune correspondance apprise avant l\'import');

		$eSale = ImportLib::import($this->getDocument($eDocument), ['deliveredAt' => self::DELIVERY]);

		$items = $this->getSaleItems($eSale);

		$this->assertEquals($eProduct['id'], $items['Carottes']['product']['id'], 'l\'import pose le produit suggéré');
		$this->assertEquals(1, Mapping::model()->whereLabel('LOT PRIMEUR')->whereProduct($eProduct)->count(), 'la correspondance s\'apprend à l\'import');

	}

	/**
	 * Un écart entre les lignes lues et le total TTC imprimé bloque l'import, comme sur un ticket, avant
	 * même le choix du client, et l'article qui comble le manque reprend l'écart. Un total non lu ne
	 * contrôle rien, ni une ligne sans montant.
	 */
	public function testRefusesAGapToThePrintedTotal(): void {

		$eProduct = $this->createProduct('Carottes', 'kg');

		$eDocument = $this->readOther(self::FIRST, $this->getOther([
			$this->getLineOther('CAROTTES VRAC', $eProduct['id'], 4.5, 13.50, NULL),
		], total: 20.00));

		$eDocumentRead = $this->fillRead($eDocument);

		$this->assertEquals(6.50, $eDocumentRead['control']['amountGap']);
		$this->assertEquals(6.50, DocumentLib::getControl($this->getDocument($eDocument), LineLib::getByDocument($eDocument), \structure\StructureLib::getById($this->eStructure['id']))['amountGap'], 'l\'écart ne dépend pas du client');
		$this->assertEquals(13.50, $eDocumentRead['control']['amount']);
		$this->assertFalse($eDocumentRead['control']['ready']);

		$fw = new \FailWatch();

		try {
			ImportLib::import($this->getDocument($eDocument), ['deliveredAt' => self::DELIVERY]);
		} catch(\FailAction) {
		}

		$this->assertTrue($fw->has('Document::controlAmount'), (string)$fw);

		$eLine = new Line(['document' => DocumentLib::getById($eDocument['id'])]);

		LineLib::fillRemainder($eLine);

		$this->assertEquals(6.50, $eLine['amountIncludingVat'], 'l\'article qui comble le manque');

		$eDocumentUnread = $this->readOther(self::FIRST, $this->getOther([
			$this->getLineOther('CAROTTES VRAC', $eProduct['id'], 4.5, 13.50, NULL),
		], total: NULL));

		$this->assertEquals(NULL, $this->fillRead($eDocumentUnread)['control']['amountGap'], 'un total non lu ne se compare pas');

		ImportLib::import($this->getDocument($eDocumentUnread), ['deliveredAt' => self::DELIVERY]);

		$eDocumentPriceless = $this->readOther(self::FIRST, $this->getOther([
			$this->getLineOther('CAROTTES VRAC', $eProduct['id'], 4.5, 13.50, NULL),
			$this->getLineOther('POIREAUX', $eProduct['id'], 2, NULL, NULL),
		], total: 20.00));

		$this->assertEquals(NULL, $this->fillRead($eDocumentPriceless)['control']['amountGap'], 'une ligne sans montant ne laisse pas de somme à comparer');

	}

	/**
	 * La vente d'un client professionnel se calcule hors taxes ligne à ligne, et son arrondi la fait
	 * différer d'un centime du total imprimé : ce n'est pas une erreur de lecture, l'import passe.
	 */
	public function testRoundingOfAnExcludingVatSaleDoesNotBlock(): void {

		$eCustomerPro = $this->createCustomer(\selling\Customer::PRO, NULL);

		$lines = [];

		foreach(['FRAISES' => [2, 9.00], 'ABRICOTS' => [1, 4.50], 'MIEL' => [1, 14.40], 'PESTO' => [2, 9.60], 'CHUTNEY' => [1, 3.30], 'COINGS' => [1, 3.30]] as $label => [$quantity, $amount]) {
			$lines[] = $this->getLineOther($label, $this->createProduct($label, NULL)['id'], $quantity, $amount, 5.5);
		}

		$eDocument = $this->readOther(self::FIRST, $this->getOther($lines, total: 44.10), $eCustomerPro);

		$this->assertEquals(0.0, $this->fillRead($eDocument)['control']['amountGap']);

		$eSale = \selling\SaleLib::getById(ImportLib::import($this->getDocument($eDocument), ['deliveredAt' => self::DELIVERY])['id']);

		$this->assertEquals(41.81, $eSale['priceExcludingVat']);
		$this->assertEquals(44.11, $eSale['priceIncludingVat'], 'l\'arrondi hors taxes de la vente');

	}

	public function testFreeLineWithoutAmountStaysOpen(): void {

		$eDocument = $this->readOther(self::FIRST, $this->getOther([
			$this->getLineOther('Article sans prix', NULL, 2, NULL, NULL),
		]));

		$eLine = LineLib::getByDocument($eDocument)->first();

		$fw = new \FailWatch();

		$eLine->build(LineLib::getPropertiesUpdate('free'), ['free' => '1'], new \PropertyList('update'));

		$this->assertTrue($fw->has('Line::free.order'), 'sans montant, une ligne sans produit n\'a aucun prix');
		$this->assertFalse(LineLib::getByDocument($eDocument)->first()->acceptUpdateFree(), 'la roue de la ligne ne le propose pas');

		// Ce que la fiche prépare (`document.p.php`) : la ligne sans prix, que son tableau montre d'un tiret
		$eDocument = DocumentLib::getById($eDocument['id']);
		$eDocument['customer'] = \selling\CustomerLib::getById($eDocument['customer']);
		DocumentLib::fillRead($eDocument, $this->eStructure, LineLib::getByDocument($eDocument));

		$this->assertEquals(['unitPriceShown' => NULL, 'unitPriceTaxes' => NULL], $eDocument['cLine']->first()->extracts(['unitPriceShown', 'unitPriceTaxes']), 'aucun prix unitaire');

	}

	/**
	 * Dépose un document d'une photo et le fait lire : `$first` est le relevé, `$other` la vente proposée
	 * (`autre`), dont chaque ligne désigne son produit par son id dans le catalogue que la lecture reçoit.
	 */
	private function readOther(array $first, array $other, \selling\Customer $eCustomer = new \selling\Customer()): Document {

		$eDocument = new Document(['customer' => $eCustomer->empty() ? $this->getCustomer() : $eCustomer]);

		DocumentLib::create($eDocument, new \Collection([FileLib::build(base64_decode(self::PNG), 0)]));

		$read = function(\structure\Structure $eStructure, \Collection $cFile, string $deposited, bool $single, \Closure $catalog) use($first, $other): array {

			[$cProduct] = $catalog();

			$other['lignes'] = array_map(fn(array $line) => [
				'produit' => ($line['produit'] !== NULL and $cProduct->offsetExists($line['produit'])) ? $cProduct[$line['produit']] : new \product\Product(),
			] + $line, $other['lignes']);

			return $first + ['articles' => [], 'autre' => $other];

		};

		$this->read($eDocument, $read);

		return $this->getDocument($eDocument);

	}

	private function getOther(array $lines, string $base = 'ttc', ?float $total = 61.50, array $remarks = [], ?float $vat = NULL): array {

		return [
			'base' => $base,
			'total' => $total,
			'tva' => $vat,
			'date_document' => NULL,
			'remarques' => $remarks,
			'lignes' => $lines,
		];

	}

	private function getLineOther(string $label, ?int $product, ?float $quantity, ?float $amount, ?float $rate, ?float $unitPrice = NULL): array {

		return [
			'libelle' => $label,
			'produit' => $product,
			'quantite' => $quantity,
			'montant' => $amount,
			'prix_unitaire' => $unitPrice,
			'taux' => $rate,
		];

	}

	/** Le document tel que sa fiche le lit, avec son client s'il en a un. */
	private function fillRead(Document $eDocument): Document {

		$eDocument = $this->getDocument($eDocument);
		$eDocument['customer'] = \selling\CustomerLib::getById($eDocument['customer']);

		DocumentLib::fillRead($eDocument, \structure\StructureLib::getById($this->eStructure['id']), LineLib::getByDocument($eDocument));

		return $eDocument;

	}

	/** Les lignes du document, par libellé. */
	private function getLines(Document $eDocument): \Collection {

		$cLine = new \Collection();

		foreach(LineLib::getByDocument($eDocument) as $eLine) {
			$cLine[$eLine['label']] = $eLine;
		}

		return $cLine;

	}

}
?>
