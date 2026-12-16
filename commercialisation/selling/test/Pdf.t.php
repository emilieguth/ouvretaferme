<?php
namespace selling;

/**
 * Photographie du contenu des documents PDF d'une vente, avant leur rendu par
 * Chrome : les étiquettes (PdfUi::getLabels(), une par article de plant), le
 * bon de commande et le bon de livraison (PdfUi::getOrderForm(),
 * getDeliveryNote()). Le test lit le HTML que le navigateur headless reçoit
 * (selling/view/pdf.v.php), le fichier PDF lui-même relève du contrôle Chrome
 * de tests/recette.md (PdfLib::build() lance node sur l'URL de dev).
 *
 * Écrit sur l'existant avant le chantier variantes-de-produits, à rejouer avant
 * chaque lot.
 *
 * Isolation : une transaction par méthode, annulée en tearDown(). Aucun
 * rollBack() sur les chemins joués.
 *
 * Lancement : dev/test package=selling file=Pdf
 */
class PdfTest extends \catalog\CatalogFixtureTest {

	protected function getTransactionModel(): \ModuleModel {
		return new ItemModel();
	}

	private function createProductWithProfile(string $name, string $profile, array $more = []): \product\Product {

		$eProduct = new \product\Product($more + [
			'structure' => $this->eStructure, 'status' => \product\Product::ACTIVE, 'profile' => $profile, 'name' => $name,
			'unit' => $this->getUnitKg(), 'plant' => new \plant\Plant(), 'duplicateOf' => new \product\Product(), 'distribution' => \product\Product::PRODUCTION,
			'vat' => 2, 'organic' => \product\Product::NO, 'qualities' => new \Set(), 'private' => TRUE, 'privatePrice' => 3.0, 'pro' => TRUE, 'proPrice' => 2.0,
		]);

		\product\ProductLib::create($eProduct);

		return $eProduct;

	}

	private function addItems(Sale $eSale, array $lines): void {

		$input = [];

		foreach($lines as $position => $line) {

			$line += ['product' => '', 'nature' => Item::GOOD, 'organic' => \product\Product::NO, 'qualities' => [], 'name' => '', 'packaging' => '', 'locked' => Item::PRICE, 'unit' => '', 'unitPrice' => 3.0, 'unitPriceDiscount' => '', 'number' => 1, 'price' => '', 'vatRate' => 5.5];

			foreach($line as $property => $value) {
				$input[$property][$position] = $value;
			}

		}

		$fw = new \FailWatch();
		$cItem = ItemLib::buildFromInput($eSale, $input, TRUE);
		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		ItemLib::createCollection($eSale, $cItem);

	}

	/** Étiquettes : une par article de plant, autant que de colis, jamais pour les autres profils. */
	public function testLabels(): void {

		$eSale = $this->createSale(properties: ['preparationStatus' => Sale::DRAFT]);
		$eProductPlant = $this->createProductWithProfile('Étiquette courgette', \product\Product::PLANT, ['variety' => 'Verte']);
		$eProductBoxed = $this->createProductWithProfile('Étiquette colis', \product\Product::PLANT);
		$eProductFood = $this->createProductWithProfile('Étiquette confiture', \product\Product::FOOD);

		$this->addItems($eSale, [
			0 => ['product' => $eProductPlant['id'], 'number' => 2.5],
			1 => ['product' => $eProductBoxed['id'], 'number' => 2, 'packaging' => 3],
			2 => ['product' => $eProductFood['id'], 'number' => 1],
			3 => ['nature' => Item::SERVICE, 'name' => 'Sans produit', 'number' => 1],
		]);

		$cSale = SaleLib::getForLabelsByIds($this->eStructure, [$eSale['id']], selectItems: TRUE);
		$this->assertEquals(1, $cSale->count());

		$html = new PdfUi()->getLabels($this->eStructure, $cSale);

		$this->assertEquals(3, substr_count($html, 'pdf-label-customer'), 'une étiquette pour la courgette, deux pour les colis');
		$this->assertEquals(12, substr_count($html, 'pdf-label-item'), 'la planche est complétée à 12');
		$this->assertTrue(str_contains($html, 'Étiquette courgette'));
		$this->assertTrue(str_contains($html, 'Verte'), 'la variété est imprimée');
		$this->assertTrue(str_contains($html, 'Étiquette colis'));
		$this->assertFalse(str_contains($html, 'Étiquette confiture'), 'pas d\'étiquette hors profil plant');
		$this->assertFalse(str_contains($html, 'Sans produit'));
		$this->assertTrue(str_contains($html, 'kg'), 'l\'unité de l\'article est imprimée');

		// Une seule étiquette porte le nom du client et sa quantité
		$eCustomer = $cSale->first()['customer'];
		$this->assertTrue(str_contains($html, encode($eCustomer['name'])));

	}

	/**
	 * Une vente sans article est permise (brouillon pas encore rempli, articles tous retirés). Ses
	 * étiquettes levaient « Undefined array key "" » (vu en production le 25/09/2026 sur la vente
	 * 403098), et le regroupement par client d'une date de boutique s'arrêtait sur une erreur fatale.
	 */
	public function testLabelsOfSaleWithoutItems(): void {

		$eSaleEmpty = $this->createSale(properties: ['preparationStatus' => Sale::DRAFT]);
		$eSaleFilled = $this->createSale(properties: ['preparationStatus' => Sale::DRAFT]);
		$eProductPlant = $this->createProductWithProfile('Étiquette poireau', \product\Product::PLANT);

		$this->addItems($eSaleFilled, [
			0 => ['product' => $eProductPlant['id'], 'number' => 1],
		]);

		$cSale = SaleLib::getForLabelsByIds($this->eStructure, [$eSaleEmpty['id'], $eSaleFilled['id']], selectItems: TRUE);

		$this->assertEquals(2, $cSale->count(), 'la vente vide est bien chargée');

		// La clé absente n'est qu'un avertissement, que le lanceur de tests ne compte pas
		$warnings = [];

		set_error_handler(function(int $code, string $message, string $file, int $line) use(&$warnings): bool {
			$warnings[] = $message.' ('.basename($file).':'.$line.')';
			return TRUE;
		});

		try {
			$html = new PdfUi()->getLabels($this->eStructure, $cSale);
		} finally {
			restore_error_handler();
		}

		$this->assertEquals([], $warnings, 'les étiquettes passent sur une vente vide sans avertissement');
		$this->assertEquals(1, substr_count($html, 'pdf-label-customer'), 'une seule étiquette, pour le poireau');

		$cSaleByCustomer = SaleLib::reorderSalesByCustomerForLabels($cSale);

		$this->assertEquals(
			[$eSaleFilled['id']],
			$cSaleByCustomer->first()['cSale']->getIds(),
			'le regroupement par client ne garde que la vente qui porte des articles'
		);

	}

	/** Bon de commande et bon de livraison : les articles avec nom, unité, surgelé ; le bon de livraison ignore les services. */
	public function testOrderFormAndDeliveryNote(): void {

		$eSale = $this->createSale(properties: ['preparationStatus' => Sale::DRAFT]);
		$eProductFrozen = $this->createProductWithProfile('Document surgelé', \product\Product::FOOD, ['frozen' => TRUE]);
		$eProductPlant = $this->createProductWithProfile('Document plant', \product\Product::PLANT);

		$this->addItems($eSale, [
			0 => ['product' => $eProductFrozen['id'], 'number' => 2, 'unitPrice' => 4.0, 'unitPriceDiscount' => 3.5],
			1 => ['product' => $eProductPlant['id'], 'number' => 1.5],
			2 => ['nature' => Item::SERVICE, 'name' => 'Prestation document', 'number' => 1],
		]);

		$eSale = SaleLib::getById($eSale['id']);
		$eSale['customer']['user'] = \user\UserLib::getById($eSale['customer']['user']);

		// Ce que PdfLib::generateBusinessFromInput() pose sur la vente avant le rendu
		$eSale['orderFormValidUntil'] = NULL;
		$eSale['orderFormPaymentCondition'] = $this->eStructure->conf(Configuration::class)['orderFormPaymentCondition'];
		$eSale['orderFormHeader'] = $this->eStructure->conf(Configuration::class)['orderFormHeader'];
		$eSale['orderFormFooter'] = $this->eStructure->conf(Configuration::class)['orderFormFooter'];
		$eSale['deliveryNoteDate'] = $eSale['deliveredAt'];
		$eSale['deliveryNoteHeader'] = $this->eStructure->conf(Configuration::class)['deliveryNoteHeader'];
		$eSale['deliveryNoteFooter'] = $this->eStructure->conf(Configuration::class)['deliveryNoteFooter'];

		$cItem = ItemLib::getBySaleForDocument($eSale, Pdf::ORDER_FORM);
		$this->assertEquals(3, $cItem->count());

		$html = new PdfUi()->getOrderForm($eSale, 'BC-TEST', $this->eStructure, $cItem);

		$this->assertTrue(str_contains($html, 'BC-TEST'));
		$this->assertTrue(str_contains($html, 'Document surgelé'));
		$this->assertTrue(str_contains($html, \product\ProductUi::getFrozenIcon()), 'le pictogramme surgelé suit le produit');

		// Le réglage se pose sur l'élément mémoïsé que getItemRow() relit, le temps d'un rendu
		$eConfiguration = $this->eStructure->conf(Configuration::class);
		$documentItemDetails = $eConfiguration['documentItemDetails'];
		$eConfiguration['documentItemDetails'] = new \Set(Configuration::ADDITIONAL | Configuration::PACKAGING);

		try {
			$htmlWithoutFrozen = new PdfUi()->getOrderForm($eSale, 'BC-TEST', $this->eStructure, $cItem);
		} finally {
			$eConfiguration['documentItemDetails'] = $documentItemDetails;
		}

		$this->assertTrue(str_contains($htmlWithoutFrozen, 'Document surgelé'), 'l\'article reste imprimé');
		$this->assertFalse(str_contains($htmlWithoutFrozen, \product\ProductUi::getFrozenIcon()), 'surgelé décoché, le pictogramme ne s\'imprime plus');
		$this->assertTrue(str_contains($html, 'Document plant'));
		$this->assertTrue(str_contains($html, 'Prestation document'));
		$this->assertTrue(str_contains($html, 'kg'));
		$eItemFrozen = $cItem->find(fn($eItem) => $eItem['product']->notEmpty() and $eItem['product']->is($eProductFrozen), limit: 1, clone: FALSE);
		$this->assertTrue(str_contains($html, new \product\PriceUi()->priceWithoutDiscount(4.0, \product\UnitUi::getBy($eItemFrozen['unit'], short: TRUE))), 'le prix barré est imprimé');

		$cItem = ItemLib::getBySaleForDocument($eSale, Pdf::DELIVERY_NOTE);
		$this->assertEquals(2, $cItem->count(), 'le bon de livraison ne liste que les biens');

		$html = new PdfUi()->getDeliveryNote($eSale, 'BL-TEST', $this->eStructure, $cItem);

		$this->assertTrue(str_contains($html, 'BL-TEST'));
		$this->assertTrue(str_contains($html, 'Document plant'));
		$this->assertFalse(str_contains($html, 'Prestation document'));

		// Sans article, pas de document (PdfLib::generateBusinessFromInput())
		$eSaleEmpty = $this->createSale(properties: ['preparationStatus' => Sale::DRAFT]);
		$fw = new \FailWatch();
		$ePdf = PdfLib::generateBusinessFromInput(Pdf::ORDER_FORM, $eSaleEmpty, []);
		$this->assertTrue($ePdf->empty());
		$this->assertTrue($fw->has('Pdf::emptySale'), json_encode($fw->get()));

	}

	/**
	 * Un rendu qui échoue ne laisse rien derrière lui : ni le document qu'il créait, qui resterait sans
	 * contenu et s'afficherait comme expiré, ni la perte du bon de livraison qu'il devait remplacer
	 * (PdfLib::generateBusiness()). En production, Chrome n'a pas démarré dans ses 30 secondes ; ici,
	 * l'échec vient de la clé distante retirée, qui fait lever PdfLib::build() au même endroit.
	 */
	public function testAFailedRenderingLeavesTheDocumentsAsTheyWere(): void {

		$eSale = SaleLib::getById($this->createSale(properties: ['preparationStatus' => Sale::DRAFT])['id']);

		$ePdfContent = new PdfContent();
		PdfContent::model()->insert($ePdfContent);

		// Le bon de livraison déjà rendu, que le nouveau rendu doit remplacer s'il aboutit
		$ePdfPrevious = new Pdf([
			'type' => Pdf::DELIVERY_NOTE,
			'sale' => $eSale,
			'name' => 'BL-AVANT',
			'crc32' => $eSale['crc32'],
			'structure' => $eSale['structure'],
			'content' => $ePdfContent,
			'createdAt' => Pdf::model()->now(),
		]);
		Pdf::model()->insert($ePdfPrevious);

		$key = \Lime::getRemoteKey('selling');
		\Lime::setRemoteKey('selling', NULL);

		try {

			foreach([Pdf::DELIVERY_NOTE, Pdf::ORDER_FORM] as $type) {

				try {
					PdfLib::generateBusiness($type, $eSale);
					$this->fail('le rendu '.$type.' devait échouer');
				} catch(\Exception $e) {
					$this->assertEquals('Missing remote key \'selling\'', $e->getMessage());
				}

			}

		} finally {
			\Lime::setRemoteKey('selling', $key);
		}

		$cPdf = Pdf::model()
			->select(['id', 'name'])
			->whereSale($eSale)
			->getCollection();

		$this->assertEquals([$ePdfPrevious['id'] => 'BL-AVANT'], $cPdf->getColumn('name', 'id'), 'seul reste le bon de livraison d\'avant');

	}

}
?>
