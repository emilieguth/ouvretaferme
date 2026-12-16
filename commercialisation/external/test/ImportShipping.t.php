<?php
namespace external;

/**
 * Une facture qui porte des frais de livraison les donne à la livraison de la vente importée
 * (`Sale.shipping`, `Sale.shippingVatRate`), comme « Nouvelle vente » : la ligne s'associe au produit
 * des frais de livraison de la structure, qu'une facture admet et qu'un ticket de balance refuse
 * (`Document::getProfilesExcluded()`). Les frais se lisent à un seul taux et jamais négatifs ; à zéro,
 * une expédition offerte, la vente n'a pas de livraison.
 *
 * Le produit des frais de livraison est celui de la structure de décor, lu et jamais créé : créé dans
 * la transaction, il resterait dans le cache de `ProductLib::getShippingByStructure()` sous l'id d'une
 * ligne annulée.
 *
 * Lancement : dev/test package=external file=ImportShipping
 */
class ImportShippingTest extends ImportFixtureTest {

	public function tearDown(): void {

		// Remet aussi la mémoire de la configuration, que les cas qui choisissent une TVA de livraison ont lue
		\selling\ConfigurationLib::updateProperty($this->eStructure, 'defaultVatShipping', NULL);

		parent::tearDown();

	}

	public function testShippingImported(): void {

		$this->setClock(self::NOW);

		$eProductShipping = $this->getShipping();

		if($eProductShipping->empty()) {
			return;
		}

		$eDocument = $this->readInvoice([
			$this->getArticle('Confiture', 20.00, 20, 3.33),
			$this->getArticle('Frais de port', 3.88, 20, 0.65),
		], 23.88, 3.98);

		$this->associate($eDocument, ['Frais de port' => $eProductShipping]);

		$eSale = ImportLib::import($this->getDocument($eDocument), $this->getInput());
		$eSale = \selling\SaleLib::getById($eSale['id']);

		$this->assertEquals(3.88, $eSale['shipping']);
		$this->assertEquals(20.0, $eSale['shippingVatRate']);
		$this->assertEquals(23.88, $eSale['priceIncludingVat'], 'le total imprimé');
		$this->assertEquals(3.98, $eSale['vat'], 'la TVA imprimée');

		$items = $this->getSaleItems($eSale);

		$this->assertEquals(2, count($items), 'un article par ligne, celui de la livraison compris');
		$this->assertEquals($eProductShipping['id'], $items[$eProductShipping['name']]['product']['id']);
		$this->assertEquals(0.65, $items[$eProductShipping['name']]['vat'], 'la TVA lue sur la ligne de livraison');

		// La correspondance retenue à l'import s'applique à la facture suivante
		$eDocumentNext = $this->readInvoice([
			$this->getArticle('Confiture', 20.00, 20, 3.33),
			$this->getArticle('Frais de port', 3.88, 20, 0.65),
		], 23.88, 3.98, number: 'F-2026-14');

		$cLine = LineLib::getByDocument($eDocumentNext);
		$eLineShipping = $cLine->find(fn(Line $eLine) => $eLine['label'] === 'Frais de port')->first();

		$this->assertEquals($eProductShipping['id'], $eLineShipping['product']['id'], 'la ligne reprend le produit des frais de livraison');
		$this->assertTrue($eLineShipping->isShipping());

	}

	/**
	 * Une ligne au nom du produit des frais de livraison le reçoit en suggestion, et une suggestion
	 * s'importe sans confirmation (`ImportLib::prepare()`) : la ligne part aux frais de livraison.
	 */
	public function testShippingSuggested(): void {

		$this->setClock(self::NOW);

		$eProductShipping = $this->getShipping();

		if($eProductShipping->empty()) {
			return;
		}

		$eDocument = $this->readInvoice([
			$this->getArticle('Confiture', 20.00, 20, 3.33),
			$this->getArticle($eProductShipping['name'], 3.88, 20, 0.65),
		], 23.88, 3.98, free: FALSE);

		foreach(LineLib::getByDocument($eDocument) as $eLine) {
			$eLine['free'] = ($eLine['label'] === 'Confiture');
			LineLib::update($eLine, ['free']);
		}

		$cLine = LineLib::getByDocument($eDocument);
		$suggestions = MappingLib::getSuggestions($this->eStructure, $cLine);
		$eLineShipping = $cLine->find(fn(Line $eLine) => $eLine['label'] === $eProductShipping['name'])->first();

		$this->assertEquals($eProductShipping['id'], array_map(fn(\product\Product $eProduct) => $eProduct['id'], $suggestions)[$eLineShipping['position']] ?? NULL, 'le produit des frais de livraison suggéré');

		$eSale = ImportLib::import($this->getDocument($eDocument), $this->getInput());
		$eSale = \selling\SaleLib::getById($eSale['id']);

		$this->assertEquals(3.88, $eSale['shipping'], 'la ligne suggérée part aux frais de livraison');
		$this->assertEquals(20.0, $eSale['shippingVatRate']);
		$this->assertEquals(23.88, $eSale['priceIncludingVat']);

	}

	public function testShippingLinesSummed(): void {

		$this->setClock(self::NOW);

		$eProductShipping = $this->getShipping();

		if($eProductShipping->empty()) {
			return;
		}

		$eDocument = $this->readInvoice([
			$this->getArticle('Confiture', 20.00, 20, 3.33),
			$this->getArticle('Frais de port', 3.88, 20, 0.65),
			$this->getArticle('Emballage isotherme', 1.12, 20, 0.19),
		], 25.00, 4.17);

		$this->associate($eDocument, ['Frais de port' => $eProductShipping, 'Emballage isotherme' => $eProductShipping]);

		$eSale = ImportLib::import($this->getDocument($eDocument), $this->getInput());
		$eSale = \selling\SaleLib::getById($eSale['id']);

		$this->assertEquals(5.00, $eSale['shipping'], 'les deux lignes de livraison additionnées');
		$this->assertEquals(20.0, $eSale['shippingVatRate']);
		$this->assertEquals(25.00, $eSale['priceIncludingVat']);
		$this->assertEquals(4.17, $eSale['vat']);

		$items = $this->getSaleItems($eSale);

		$this->assertEquals(2, count($items), 'un seul article de livraison');
		$this->assertEquals(0.84, $items[$eProductShipping['name']]['vat'], 'la TVA des deux lignes de livraison');

	}

	public function testShippingTwoRatesRefused(): void {

		$this->setClock(self::NOW);

		$eProductShipping = $this->getShipping();

		if($eProductShipping->empty()) {
			return;
		}

		$eDocument = $this->readInvoice([
			$this->getArticle('Confiture', 20.00, 20, 3.33),
			$this->getArticle('Frais de port', 3.88, 20, 0.65),
			$this->getArticle('Emballage isotherme', 2.11, 5.5, 0.11),
		], 25.99, 4.09);

		$this->associate($eDocument, ['Frais de port' => $eProductShipping, 'Emballage isotherme' => $eProductShipping]);

		$fw = $this->import($this->getDocument($eDocument), $this->getInput());

		$this->assertTrue($fw->has('Document::shippingRates'), (string)$fw);
		$this->assertNothingWritten($eDocument);

	}

	public function testShippingNegativeRefused(): void {

		$this->setClock(self::NOW);

		$eProductShipping = $this->getShipping();

		if($eProductShipping->empty()) {
			return;
		}

		$eDocument = $this->readInvoice([
			$this->getArticle('Confiture', 20.00, 20, 3.33),
			$this->getArticle('Frais de port', 3.88, 20, 0.65),
			$this->getArticle('Remise sur le port', -5.00, 20, -0.83),
		], 18.88, 3.15);

		$this->associate($eDocument, ['Frais de port' => $eProductShipping, 'Remise sur le port' => $eProductShipping]);

		$fw = $this->import($this->getDocument($eDocument), $this->getInput());

		$this->assertTrue($fw->has('Document::shippingNegative'), (string)$fw);
		$this->assertNothingWritten($eDocument);

	}

	public function testShippingFreeGivesNoShipping(): void {

		$this->setClock(self::NOW);

		$eProductShipping = $this->getShipping();

		if($eProductShipping->empty()) {
			return;
		}

		$eDocument = $this->readInvoice([
			$this->getArticle('Confiture', 20.00, 20, 3.33),
			$this->getArticle('Expédition offerte', 0.00, 20, 0.00),
		], 20.00, 3.33);

		$this->associate($eDocument, ['Expédition offerte' => $eProductShipping]);

		$eSale = ImportLib::import($this->getDocument($eDocument), $this->getInput());
		$eSale = \selling\SaleLib::getById($eSale['id']);

		$this->assertEquals(NULL, $eSale['shipping'], 'une expédition offerte ne fait aucune livraison');
		$this->assertEquals(NULL, $eSale['shippingVatRate']);
		$this->assertEquals(1, count($this->getSaleItems($eSale)), 'aucun article de livraison');
		$this->assertEquals(20.00, $eSale['priceIncludingVat']);

	}

	/**
	 * Une facture qui n'imprime pas sa TVA : la ligne de livraison prend la TVA que la structure a choisie
	 * pour la livraison, et sans ce choix elle reste à corriger (`Document::rate`).
	 */
	public function testShippingVatUnprinted(): void {

		$this->setClock(self::NOW);

		$eProductShipping = $this->getShipping();

		if($eProductShipping->empty()) {
			return;
		}

		$vatRates = \product\ProductSetting::getVatRates($this->eStructure);
		$vat20 = array_search(20.0, array_map(fn(?float $rate) => ($rate === NULL) ? NULL : (float)$rate, $vatRates), TRUE);

		$eProductJam = $this->createProduct('Confiture', unit: NULL, vat: $vat20, privatePrice: 20.0);

		$eDocument = $this->readInvoice([
			$this->getArticle('Confiture', 20.00, NULL),
			$this->getArticle('Frais de port', 3.88, NULL),
		], 23.88, NULL, free: FALSE);

		$this->associate($eDocument, ['Confiture' => $eProductJam, 'Frais de port' => $eProductShipping]);

		$this->assertEquals(NULL, $this->eStructure->conf(\selling\Configuration::class)['defaultVatShipping'], 'prémisse : la structure n\'a pas choisi de TVA de livraison');

		$fw = $this->import($this->getDocument($eDocument), $this->getInput());

		$this->assertTrue($fw->has('Document::rate'), (string)$fw);
		$this->assertNothingWritten($eDocument);

		\selling\ConfigurationLib::updateProperty($this->eStructure, 'defaultVatShipping', $vat20);

		$eSale = ImportLib::import($this->getDocument($eDocument), $this->getInput());
		$eSale = \selling\SaleLib::getById($eSale['id']);

		$this->assertEquals(3.88, $eSale['shipping']);
		$this->assertEquals(20.0, $eSale['shippingVatRate'], 'la TVA de livraison de la structure');
		$this->assertEquals(23.88, $eSale['priceIncludingVat']);
		$this->assertEquals(3.98, $eSale['vat'], '3,33 € et 0,65 € calculés depuis les taux');

	}

	/**
	 * Une facture sans TVA, la structure sans TVA de livraison : la ligne associée au produit des frais de
	 * livraison est à corriger, comme la ligne d'article sans produit, et c'est son profil qui fait choisir sa
	 * consigne à l'écran (`LineUi::getRow()`). Elle n'a que sa TVA à saisir, un autre produit la sortant
	 * des frais de livraison.
	 */
	public function testShippingVatUnprintedReason(): void {

		$this->setClock(self::NOW);

		$eProductShipping = $this->getShipping();

		if($eProductShipping->empty()) {
			return;
		}

		$eDocument = $this->readInvoice([
			$this->getArticle('Confiture', 20.00, NULL),
			$this->getArticle('Frais de port', 3.88, NULL),
		], 23.88, NULL);

		$this->associate($eDocument, ['Frais de port' => $eProductShipping]);

		$this->assertEquals(NULL, $this->eStructure->conf(\selling\Configuration::class)['defaultVatShipping'], 'prémisse : la structure n\'a pas choisi de TVA de livraison');

		$eDocument = $this->getDocument($eDocument);
		DocumentLib::fillRead($eDocument, $this->eStructure, LineLib::getByDocument($eDocument));

		$lines = [];

		foreach($eDocument['cLine'] as $eLine) {
			$lines[$eLine['label']] = $eLine;
		}

		foreach($lines as $label => $eLine) {
			$this->assertTrue($eLine['vatUnprinted'], $label.' : la ligne n\'a pas de TVA');
			$this->assertEquals('error', $eLine['state'], $label.' : la ligne est à corriger');
		}

		$this->assertTrue($lines['Frais de port']['product']->is($eProductShipping), 'la ligne de livraison garde le produit des frais de livraison');
		$this->assertEquals(\product\Product::SHIPPING, $lines['Frais de port']['product']['profile']);
		$this->assertTrue($lines['Confiture']['product']->empty(), 'la ligne d\'article n\'a pas de produit');

	}

	/** Un client professionnel achète hors taxes : les frais de livraison se lisent hors taxes aussi. */
	public function testShippingExcludingVat(): void {

		$this->setClock(self::NOW);

		$eProductShipping = $this->getShipping();

		if($eProductShipping->empty()) {
			return;
		}

		$eDocument = $this->readInvoice([
			$this->getArticle('Confiture', 20.00, 20, 4.00),
			$this->getArticle('Frais de port', 3.88, 20, 0.78),
		], 28.66, 4.78, base: 'ht', eCustomer: $this->createCustomer(\selling\Customer::PRO, NULL));

		$this->associate($eDocument, ['Frais de port' => $eProductShipping]);

		$eSale = ImportLib::import($this->getDocument($eDocument), $this->getInput());
		$eSale = \selling\SaleLib::getById($eSale['id']);

		$this->assertEquals(\selling\Sale::EXCLUDING, $eSale['taxes'], 'prémisse : une vente hors taxes');
		$this->assertEquals(3.88, $eSale['shipping'], 'les frais hors taxes');
		$this->assertEquals(20.0, $eSale['shippingVatRate']);
		$this->assertEquals(28.66, $eSale['priceIncludingVat']);
		$this->assertEquals(4.78, $eSale['vat']);

	}

	/** Le produit des frais de livraison de la structure de décor, que le cas lit sans le créer. */
	private function getShipping(): \product\Product {

		$eProduct = \product\Product::model()
			->select(['id', 'name', 'status', 'profile', 'vat'])
			->whereStructure($this->eStructure)
			->whereProfile(\product\Product::SHIPPING)
			->get();

		$this->assertDecorPresent($eProduct->notEmpty(), 'la structure de décor a son produit des frais de livraison');

		return $eProduct;

	}

	/**
	 * Une facture lue, à l'émetteur confirmé, dont chaque ligne est un article sans référence de produit
	 * tant que le cas ne l'associe pas.
	 */
	private function readInvoice(array $articles, float $total, ?float $vat, string $number = 'F-2026-13', string $base = 'ttc', \selling\Customer $eCustomer = new \selling\Customer(), bool $free = TRUE): Document {

		$eDocument = $this->readDocument([
			'type' => 'facture',
			'numero' => $number,
			'date_document' => '2026-10-01',
			'base' => $base,
			'total' => $total,
			'tva' => $vat,
			'especes' => NULL,
			'hors_especes' => NULL,
			'acquittee' => FALSE,
		], $articles, pdf: TRUE, eCustomer: $eCustomer);

		$this->assertEquals(Document::READ, $eDocument['status'], 'la facture est lue');

		DocumentLib::confirmSeller($eDocument);

		if($free) {
			foreach(LineLib::getByDocument($eDocument) as $eLine) {
				if($eLine['product']->empty()) {
					$eLine['free'] = TRUE;
					LineLib::update($eLine, ['free']);
				}
			}
		}

		return $this->getDocument($eDocument);

	}

	private function getInput(): array {
		return ['deliveredAt' => '2026-10-01', 'paid' => '0'];
	}

	private function assertNothingWritten(Document $eDocument): void {

		$this->assertEquals(Document::READ, $this->getDocument($eDocument)['status'], 'le document reste à importer');
		$this->assertEquals(0, \selling\Sale::model()->whereCustomer($this->getDocument($eDocument)['customer'])->count(), 'aucune vente au client du document');

	}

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
