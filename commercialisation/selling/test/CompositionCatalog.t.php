<?php
namespace selling;

/**
 * Une composition ouverte depuis un catalogue (chantier panier, lot catalogue-composer, retour du 2026-12-06) :
 * « Composer un panier » du menu d'un catalogue ouvre le panneau de composition du premier panier de son type, et la
 * recherche de l'étal y porte le catalogue, dont le script applique les prix.
 *
 * Ce que ce fichier garde :
 *  - les **paniers** proposés sont les paniers actifs, par nom, dont les compositions sont du type du catalogue :
 *    un panier aux particuliers se compose pour eux même s'il se vend aussi aux pros, un panier désactivé ne se
 *    propose pas, et sans panier du type le menu n'a rien à proposer ;
 *  - le **catalogue** d'une composition neuve est l'un des catalogues actifs de son type, ceux que la recherche
 *    propose ; un autre est refusé, à l'ouverture comme à l'enregistrement ;
 *  - la composition **enregistrée** garde son catalogue, que son formulaire de modification et « Repartir de »
 *    reprennent ;
 *  - ses lignes prennent le **prix du catalogue** quand leur produit y est, à l'ouverture et à la reprise ; rouverte,
 *    une ligne enregistrée garde le prix auquel elle a été composée ;
 *  - le **jeton** du catalogue est posé dans la recherche, et les liens de « Repartir de » le reportent : le script
 *    lit l'un, le serveur l'autre.
 *
 * Isolation : une transaction par méthode, annulée en tearDown().
 *
 * Lancement : dev/test package=selling file=CompositionCatalog
 */
class CompositionCatalogTest extends StallFixtureTest {

	public function testBasketByCatalog(): void {

		$this->deactivateBaskets();

		$eCatalogPrivate = $this->createCatalog(\catalog\Catalog::PRIVATE);
		$eCatalogPro = $this->createCatalog(\catalog\Catalog::PRO);

		$this->assertTrue(BasketLib::getByCatalog($eCatalogPrivate)->empty(), 'sans panier, rien à composer');

		$eProductPrivate = $this->createComposition('Panier B particuliers', 15.0);
		$eProductMixed = $this->createBasket('Panier A mixte', private: TRUE, pro: TRUE);
		$eProductPro = $this->createBasket('Panier C pro', private: FALSE, pro: TRUE);
		$eProductInactive = $this->createBasket('Panier 0 arrêté', private: FALSE, pro: TRUE);

		$this->inStructure($this->eStructure, function() use($eProductInactive) {
			$eProductInactive['status'] = \product\Product::INACTIVE;
			\product\ProductLib::update($eProductInactive, ['status']);
		});

		$this->assertEquals([$eProductMixed['id'], $eProductPrivate['id']], array_values(BasketLib::getByCatalog($eCatalogPrivate)->getIds()), 'par nom, mixte compris, pour les particuliers');
		$this->assertEquals([$eProductPro['id']], array_values(BasketLib::getByCatalog($eCatalogPro)->getIds()), 'un catalogue pro propose le panier pro, pas le mixte, ni celui des seuls particuliers, ni le désactivé');

	}

	public function testSearchCatalog(): void {

		$eCatalogPrivate = $this->createCatalog(\catalog\Catalog::PRIVATE);
		$eCatalogPro = $this->createCatalog(\catalog\Catalog::PRO);

		$eProductBasket = $this->createComposition('Panier du catalogue', 15.0);

		$eSale = $this->prepareCompositionCreate($eProductBasket);
		$this->assertTrue($eSale['eCatalog']->empty(), 'ouverte sans catalogue, la composition n\'en porte pas');

		$eSale = $this->prepareCompositionCreate($eProductBasket, $eCatalogPrivate['id']);
		$this->assertEquals($eCatalogPrivate['id'], $eSale['eCatalog']['id']);

		$caught = FALSE;

		try {
			$this->prepareCompositionCreate($eProductBasket, $eCatalogPro['id']);
		} catch(\NotExistsAction) {
			$caught = TRUE;
		}

		$this->assertTrue($caught, 'un catalogue pro ne pose pas ses prix sur un panier aux particuliers');

	}

	/** Le jeton que lit `SellingStall.init()`, et l'argument que « Repartir de » reporte : deux contrats du script et du serveur. */
	public function testTokenAndRestart(): void {

		$eCatalog = $this->createCatalog(\catalog\Catalog::PRIVATE);

		$eProductBasket = $this->createComposition('Panier au jeton', 15.0);
		// Deux produits : l'étal ne porte sa recherche, donc le jeton, qu'à partir de deux (`StallUi::get()`)
		$this->createProduct('Poireau du jeton', ['privatePrice' => 2.0]);
		$this->createProduct('Radis du jeton', ['privatePrice' => 1.0]);

		$xpath = $this->renderComposition($this->prepareCompositionCreate($eProductBasket, $eCatalog['id']));

		$this->assertEquals(1, $xpath->query('//*[@id="stall-search"]//*[contains(@class, "util-omnibox-token")][@data-value="catalog:'.$eCatalog['id'].'"]')->length, 'le jeton du catalogue est posé');
		$this->assertEquals((string)$eCatalog['id'], $xpath->query('//input[@name="catalogs[]"]')->item(0)?->getAttribute('value'), 'le formulaire poste le catalogue, que la date changée relit aussi');

		$links = $xpath->query('//*[@data-composition-restart]//a[@href]');
		$this->assertTrue($links->length > 0);

		foreach($links as $link) {
			$this->assertTrue(str_contains($link->getAttribute('href'), '&catalog='.$eCatalog['id']), $link->getAttribute('href'));
		}

		$xpath = $this->renderComposition($this->prepareCompositionCreate($eProductBasket));

		$this->assertEquals(0, $xpath->query('//*[@id="stall-search"]//a[contains(@class, "util-omnibox-token")][@data-value]')->length, 'sans catalogue, aucun jeton');
		$this->assertEquals(0, $xpath->query('//input[@name="catalogs[]"][not(@disabled)]')->length, 'sans catalogue, le champ attend un jeton');
		$this->assertEquals(1, $xpath->query('//input[@name="catalogs[]"][@disabled]')->length, 'sans catalogue, le champ attend un jeton');

	}

	/**
	 * La composition ouverte depuis le catalogue prend ses prix, s'enregistre avec lui, se rouvre à son prix du moment,
	 * et une composition neuve qui repart d'elle le reprend.
	 */
	public function testCatalogKept(): void {

		$eCatalog = $this->createCatalog(\catalog\Catalog::PRIVATE);

		$eProductBasket = $this->createComposition('Panier au catalogue', 15.0);
		$eProductLeek = $this->createProduct('Poireau du catalogue', ['privatePrice' => 2.0]);
		$eProductOut = $this->createProduct('Radis hors du catalogue', ['privatePrice' => 1.0]);

		$eOffer = $this->createOffer($eCatalog, $eProductLeek, 1.5);

		$eSale = $this->prepareCompositionCreate($eProductBasket, $eCatalog['id']);

		$this->assertEquals(1.5, $eSale['cProduct'][$eProductLeek['id']]['item']['unitPrice'], 'le produit du catalogue au prix du catalogue');
		$this->assertEquals(1.0, $eSale['cProduct'][$eProductOut['id']]['item']['unitPrice'], 'un produit hors du catalogue à son prix');

		$xpath = $this->renderComposition($eSale);
		$deliveredAt = $this->getCompositionDay();

		$eSale = $this->createCompositionFromInput($eSale, [
			'deliveredAt' => $deliveredAt,
			'catalogs' => [$xpath->query('//input[@name="catalogs[]"]')->item(0)?->getAttribute('value')]
		] + $this->getInput([
			$this->typeCard($xpath, $eProductLeek, ['number' => 2]),
			$this->typeCard($xpath, $eProductOut, ['number' => 3]),
		]));

		if($this->assertDecorPresent($eSale->notEmpty(), 'la composition enregistrée') === FALSE) {
			return;
		}

		$this->assertEquals([$eCatalog['id']], SaleLib::getById($eSale['id'])['catalogs'], 'la composition garde son catalogue');

		$cItem = $this->getItems($eSale);
		$this->assertEquals([1.5, 3.0], [$cItem[$eProductLeek['id']]['unitPrice'], $cItem[$eProductLeek['id']]['price']]);
		$this->assertEquals(1.0, $cItem[$eProductOut['id']]['unitPrice']);

		// Le prix du catalogue change après l'enregistrement : en direct, `OfferLib::update()` recalculant d'autres prix que celui-ci
		\catalog\Offer::model()->update($eOffer, ['price' => 1.25]);

		$eSaleUpdate = $this->prepareCompositionUpdate($eSale);

		$this->assertEquals($eCatalog['id'], $eSaleUpdate['eCatalog']['id'], 'rouverte, la composition repose son catalogue');
		$this->assertEquals(1, $this->renderComposition($eSaleUpdate)->query('//*[@id="stall-search"]//*[contains(@class, "util-omnibox-token")][@data-value="catalog:'.$eCatalog['id'].'"]')->length, 'rouverte, le jeton du catalogue est posé');
		$this->assertEquals([1.5, 3.0], [$eSaleUpdate['cProduct'][$eProductLeek['id']]['item']['unitPrice'], $eSaleUpdate['cProduct'][$eProductLeek['id']]['item']['price']], 'rouverte, une ligne enregistrée garde le prix auquel elle a été composée');
		$this->assertEquals(1.0, $eSaleUpdate['cProduct'][$eProductOut['id']]['item']['unitPrice'], 'rouverte, un produit hors du catalogue garde son prix');

		// Une composition neuve du même panier, ouverte sans catalogue, repart de la composition enregistrée
		$eSaleNew = $this->prepareCompositionCreate($eProductBasket);
		$this->assertTrue($eSaleNew['eCatalog']->empty());

		ItemLib::generateItemsByCustomer($eSaleNew['cProduct'], $eSaleNew['customer'], $eSaleNew);
		CompositionLib::fillWithRestart($eSaleNew, 'sale', date('Y-m-d', strtotime($deliveredAt.' + 7 days')), $eSale['id']);

		$this->assertEquals('sale', $eSaleNew['compositionFrom']);
		$this->assertEquals($eCatalog['id'], $eSaleNew['eCatalog']['id'], 'repartie d\'une composition, la neuve prend son catalogue');
		$this->assertEquals([1.25, 2.5], [$eSaleNew['cProduct'][$eProductLeek['id']]['item']['unitPrice'], $eSaleNew['cProduct'][$eProductLeek['id']]['item']['price']], 'reprise, au prix du catalogue');
		$this->assertEquals([1.0, 3.0], [$eSaleNew['cProduct'][$eProductOut['id']]['item']['unitPrice'], $eSaleNew['cProduct'][$eProductOut['id']]['item']['price']], 'reprise, hors du catalogue au prix du jour');
		$this->assertEquals(5.5, $eSaleNew['compositionGauge']['value'], 'la jauge compte les prix du catalogue');

	}

	/** Le catalogue posté avec la composition est l'un des catalogues actifs de son type, dans sa structure, et un seul. */
	public function testCatalogRefused(): void {

		$eCatalogPrivate = $this->createCatalog(\catalog\Catalog::PRIVATE);
		$eCatalogPrivateOther = $this->createCatalog(\catalog\Catalog::PRIVATE);
		$eCatalogPro = $this->createCatalog(\catalog\Catalog::PRO);
		$eCatalogForeign = $this->createCatalog(\catalog\Catalog::PRIVATE, new \structure\Structure(['id' => \structure\FixtureLib::F2]));

		$eProductBasket = $this->createComposition('Panier refusé', 15.0);

		$build = function(array $catalogs) use($eProductBasket): array {

			$eSale = $this->prepareCompositionCreate($eProductBasket);

			$fw = new \FailWatch();
			$eSale->build(SaleLib::getPropertiesCreate()($eSale), ['deliveredAt' => $this->getCompositionDay(), 'catalogs' => $catalogs], new \PropertyList('create'));

			return [$fw->has('Sale::catalogs.composition'), $eSale['catalogs'] ?? NULL];

		};

		$this->assertEquals([FALSE, [$eCatalogPrivate['id']]], $build([(string)$eCatalogPrivate['id']]));
		$this->assertEquals([FALSE, NULL], $build([]), 'sans catalogue, la composition n\'en garde pas');
		$this->assertTrue($build([(string)$eCatalogPro['id']])[0], 'un catalogue pro, pour un panier aux particuliers');
		$this->assertTrue($build([(string)$eCatalogForeign['id']])[0], 'le catalogue d\'une autre structure');
		$this->assertTrue($build([(string)$eCatalogPrivate['id'], (string)$eCatalogPrivateOther['id']])[0], 'deux catalogues');

	}

	private function createOffer(\catalog\Catalog $eCatalog, \product\Product $eProduct, float $price): \catalog\Offer {

		$eOffer = new \catalog\Offer([
			'structure' => $this->eStructure,
			'type' => $eCatalog['type'],
			'catalog' => $eCatalog,
			'product' => $eProduct,
			'price' => $price,
			'priceInitial' => NULL
		]);

		\catalog\OfferLib::create($eOffer);

		return $eOffer;

	}

	private function createCatalog(string $type, \structure\Structure $eStructure = new \structure\Structure()): \catalog\Catalog {

		$eCatalog = new \catalog\Catalog(['structure' => $eStructure->empty() ? $this->eStructure : $eStructure]);

		$fw = new \FailWatch();
		$eCatalog->build(\catalog\CatalogLib::getPropertiesCreate(), ['name' => 'Catalogue composé '.uniqid(), 'type' => $type, 'availability' => \catalog\Catalog::CUSTOM], new \PropertyList('create'));
		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		\catalog\CatalogLib::create($eCatalog);

		// `CatalogLib::getByStructure()` lit un cache par structure, rempli avant la création
		new \ReflectionProperty(\catalog\CatalogCrud::class, 'cache')->setValue(NULL, []);

		return $eCatalog;

	}

	private function createBasket(string $name, bool $private, bool $pro): \product\Product {

		return $this->createProduct($name, [
			'profile' => \product\Product::BASKET,
			'compositionVisibility' => \product\Product::PRIVATE,
			'plant' => NULL,
			'unit' => NULL,
			'private' => $private,
			'privatePrice' => $private ? 15.0 : NULL,
			'pro' => $pro,
			'proPrice' => $pro ? 12.0 : NULL,
		]);

	}

	/** Les paniers actifs que la structure du test porte déjà passent inactifs, le temps de la transaction. */
	private function deactivateBaskets(): void {

		$this->inStructure($this->eStructure, function() {

			foreach(\product\ProductLib::getBasketsByStructure($this->eStructure) as $eProduct) {
				$eProduct['status'] = \product\Product::INACTIVE;
				\product\ProductLib::update($eProduct, ['status']);
			}

		});

	}

}
?>
