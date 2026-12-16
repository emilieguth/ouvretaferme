<?php
namespace external;

/**
 * Une facture lève l'exclusion des produits composés et des frais de livraison, une commande celle des
 * seuls produits composés (`Document::getProfilesExcluded()`, `ImportSheetComposition.t.php`) : un ticket
 * de balance ne les propose ni dans sa gamme, ni en suggestion, ni à la recherche, n'applique pas la
 * correspondance qu'une facture a retenue au même libellé, et refuse le produit posté. Un service reste
 * refusé partout.
 *
 * Lancement : dev/test package=external file=ImportBalanceProfiles
 */
class ImportBalanceProfilesTest extends ImportFixtureTest {

	public function testBalanceProposesNeitherShippingNorComposition(): void {

		$this->setClock(self::NOW);

		$eProductShipping = $this->getShipping();

		if($eProductShipping->empty()) {
			return;
		}

		$eProductBox = $this->createProfile(\product\Product::COMPOSITION, 'Coffret du décor');
		$eProductService = $this->createProfile(\product\Product::SERVICE, 'Atelier du décor');

		$eDocumentBalance = $this->readDocument(['total' => 20.00, 'tva' => 1.04, 'especes' => 20.00], [
			$this->getArticle($eProductShipping['name'], 10.00, 5.5, 0.52),
			$this->getArticle($eProductBox['name'], 10.00, 5.5, 0.52),
		]);

		$eDocumentInvoice = $this->readInvoice([
			$this->getArticle($eProductShipping['name'], 10.00, 5.5, 0.52),
			$this->getArticle($eProductBox['name'], 10.00, 5.5, 0.52),
		]);

		$cProductBalance = MappingLib::getProducts($this->eStructure, $eDocumentBalance);
		$cProductInvoice = MappingLib::getProducts($this->eStructure, $eDocumentInvoice);

		$this->assertFalse($cProductBalance->offsetExists($eProductShipping['id']), 'pas de livraison dans la gamme d\'un ticket de balance');
		$this->assertFalse($cProductBalance->offsetExists($eProductBox['id']), 'pas de composition dans la gamme d\'un ticket de balance');
		$this->assertTrue($cProductInvoice->offsetExists($eProductShipping['id']), 'la livraison dans la gamme d\'une facture');
		$this->assertTrue($cProductInvoice->offsetExists($eProductBox['id']), 'la composition dans la gamme d\'une facture');
		$this->assertFalse($cProductBalance->offsetExists($eProductService['id']), 'pas de service sur un ticket de balance');
		$this->assertFalse($cProductInvoice->offsetExists($eProductService['id']), 'pas de service sur une facture');

		$cLineBalance = LineLib::getByDocument($eDocumentBalance);
		$suggestions = MappingLib::getSuggestions($this->eStructure, $cLineBalance);

		foreach($suggestions as $eProductSuggested) {
			$this->assertFalse(in_array($eProductSuggested['id'], [$eProductShipping['id'], $eProductBox['id']], TRUE), 'aucune suggestion de livraison ni de composition sur un ticket de balance');
		}

		// Les produits du cas se cherchent par leur numéro : l'index plein texte de MySQL ne voit pas les
		// lignes que la transaction de la méthode n'a pas encore validées
		$queryBox = '#'.$eProductBox['id'];
		$queryService = '#'.$eProductService['id'];

		$eLineBalance = $cLineBalance->first();
		$eLineInvoice = LineLib::getByDocument($eDocumentInvoice)->first();

		$this->assertFalse(in_array($eProductShipping['id'], MappingLib::getFromQuery($this->eStructure, $eLineBalance, 'livraison')->getIds(), TRUE), 'la recherche d\'un ticket de balance ne rend pas la livraison');
		$this->assertFalse(in_array($eProductBox['id'], MappingLib::getFromQuery($this->eStructure, $eLineBalance, $queryBox)->getIds(), TRUE), 'la recherche d\'un ticket de balance ne rend pas la composition');
		$this->assertTrue(in_array($eProductShipping['id'], MappingLib::getFromQuery($this->eStructure, $eLineInvoice, 'livraison')->getIds(), TRUE), 'la recherche d\'une facture rend la livraison');
		$this->assertTrue(in_array($eProductBox['id'], MappingLib::getFromQuery($this->eStructure, $eLineInvoice, $queryBox)->getIds(), TRUE), 'la recherche d\'une facture rend la composition');
		$this->assertFalse(in_array($eProductService['id'], MappingLib::getFromQuery($this->eStructure, $eLineInvoice, $queryService)->getIds(), TRUE), 'la recherche d\'une facture ne rend pas le service');

	}

	/** Le produit posté sur une ligne : la composition refusée sur un ticket de balance, le service partout. */
	public function testPostedProductRefused(): void {

		$this->setClock(self::NOW);

		$eProductBox = $this->createProfile(\product\Product::COMPOSITION, 'Coffret du décor');
		$eProductService = $this->createProfile(\product\Product::SERVICE, 'Atelier du décor');

		$eDocumentBalance = $this->readDocument(['total' => 10.00, 'tva' => 0.52, 'especes' => 10.00], [
			$this->getArticle('Coffret', 10.00, 5.5, 0.52),
		]);

		$eDocumentInvoice = $this->readInvoice([
			$this->getArticle('Coffret', 10.00, 5.5, 0.52),
		]);

		$this->assertFalse($this->buildProduct($eDocumentBalance, $eProductBox)->ok(), 'une composition postée sur un ticket de balance');
		$this->assertTrue($this->buildProduct($eDocumentBalance, $eProductBox)->has('Line::product.check'));
		$this->assertTrue($this->buildProduct($eDocumentInvoice, $eProductBox)->ok(), 'une composition postée sur une facture');
		$this->assertTrue($this->buildProduct($eDocumentInvoice, $eProductService)->has('Line::product.check'), 'un service posté sur une facture');

	}

	/**
	 * Les frais de livraison retenus sur une facture ne s'appliquent pas à la ligne du même libellé d'un
	 * ticket de balance : elle reste à associer.
	 */
	public function testInvoiceMappingNotAppliedToBalance(): void {

		$this->setClock(self::NOW);

		$eProductShipping = $this->getShipping();

		if($eProductShipping->empty()) {
			return;
		}

		$eDocumentInvoice = $this->readInvoice([
			$this->getArticle('Confiture', 20.00, 20, 3.33),
			$this->getArticle('Port colissimo', 3.88, 20, 0.65),
		], 23.88, 3.98);

		foreach(LineLib::getByDocument($eDocumentInvoice) as $eLine) {
			$eLine['free'] = ($eLine['label'] === 'Confiture');
			LineLib::update($eLine, ['free']);
		}

		$this->associate($eDocumentInvoice, ['Port colissimo' => $eProductShipping]);

		ImportLib::import($this->getDocument($eDocumentInvoice), ['deliveredAt' => '2026-10-01', 'paid' => '0']);

		$this->assertTrue(Mapping::model()->whereLabel('Port colissimo')->whereProduct($eProductShipping)->exists(), 'prémisse : la facture a retenu la correspondance');

		$eDocumentBalance = $this->readDocument(['total' => 3.88, 'tva' => 0.65, 'especes' => 3.88], [
			$this->getArticle('Port colissimo', 3.88, 20, 0.65),
		]);

		$eLine = LineLib::getByDocument($eDocumentBalance)->first();

		$this->assertTrue($eLine['product']->empty(), 'la ligne du ticket de balance reste à associer');
		$this->assertTrue($eLine['eProductIncompatible']->empty(), 'sans message d\'unité incompatible');

	}

	private function buildProduct(Document $eDocument, \product\Product $eProduct): \FailWatch {

		$fw = new \FailWatch();

		$eLine = LineLib::getByDocument($eDocument)->first();
		$eLine->build(['product'], ['product' => $eProduct['id']]);

		return $fw;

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

	private function createProfile(string $profile, string $name): \product\Product {

		$eProduct = new \product\Product([
			'structure' => $this->eStructure,
			'status' => \product\Product::ACTIVE,
			'profile' => $profile,
			'compositionVisibility' => ($profile === \product\Product::COMPOSITION) ? \product\Product::PRIVATE : NULL,
			'name' => $name,
			'unit' => new \product\Unit(),
			'plant' => new \plant\Plant(),
			'duplicateOf' => new \product\Product(),
			'vat' => 2,
			'organic' => \product\Product::NO,
			'qualities' => new \Set([]),
			'private' => TRUE,
			'privatePrice' => 10.0,
			'privatePriceSteps' => [],
			'pro' => FALSE,
			'proPrice' => NULL,
		]);

		// Sans build() : il jugerait le formulaire produit, que le cas fixe à des valeurs valides ; le cas
		// éprouve quels profils un document admet, pas la création du produit
		\product\ProductLib::create($eProduct);

		return \product\Product::model()
			->select(['id', 'name', 'status', 'profile'])
			->whereId($eProduct['id'])
			->get();

	}

	private function readInvoice(array $articles, float $total = 20.00, float $vat = 1.04): Document {

		$eDocument = $this->readDocument([
			'type' => 'facture',
			'numero' => 'F-2026-31',
			'date_document' => '2026-10-01',
			'total' => $total,
			'tva' => $vat,
			'especes' => NULL,
			'hors_especes' => NULL,
			'acquittee' => FALSE,
		], $articles, pdf: TRUE);

		$this->assertEquals(Document::READ, $eDocument['status'], 'la facture est lue');

		DocumentLib::confirmSeller($eDocument);

		return $this->getDocument($eDocument);

	}

}
?>
