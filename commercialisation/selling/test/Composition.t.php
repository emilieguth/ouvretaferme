<?php
namespace selling;

/**
 * Les repères de composition (chantier paniers, lot L1) : la jauge de valeur et l'ardoise du jour.
 *
 * Ce que ce fichier garde :
 *  - la **jauge** est bornée à COMPOSITION_GAUGE_SCALE fois le prix, et le même calcul tourne en JS
 *    à chaque geste sur le bon (`composition.js`) : un changement d'un côté doit se voir ici ;
 *  - l'**ardoise** ne prend que les compositions de la structure en cours le jour de la composition
 *    ouverte, et parmi elles celles que le navigateur a cochées ; elle les range du panier le moins
 *    cher au plus cher et met un même produit sur une seule ligne ;
 *  - l'**adresse du PDF** passe à la ligne de commande sans échappement : elle ne porte que des ids
 *    retenus par le serveur, jamais la valeur postée.
 *  - la **modification du contenu** sur le web remplace les articles, refuse une liste vide, ignore
 *    une composition verrouillée et ne touche pas au contrat de l'API ; elle garde un produit supprimé
 *    depuis, et son panneau arrive avec son bon, avec l'unité de l'article et le badge d'un produit qui
 *    n'est plus proposé.
 *
 * Les paniers et les produits qu'ils composent sont ceux du décor, posés dans la transaction de la
 * méthode ; les compositions sont créées par l'API, le geste réel.
 *
 * Isolation : une transaction par méthode, annulée en tearDown().
 *
 * Lancement : dev/test package=selling file=Composition
 */
class CompositionTest extends \catalog\CatalogFixtureTest {

	protected function getTransactionModel(): \ModuleModel {
		return new SaleModel();
	}

	/** Le panier le moins cher du décor, aux particuliers seulement. */
	private function getProductComposition(): \product\Product {

		return $this->once('productComposition', fn() => $this->createProduct('Petit panier du décor', [
			'profile' => \product\Product::COMPOSITION,
			'compositionVisibility' => \product\Product::PRIVATE,
			'plant' => NULL,
			'unit' => NULL,
			'privatePrice' => 12.0,
			'pro' => FALSE,
			'proPrice' => NULL,
		]));

	}

	/** Le second panier du décor, plus cher que le premier. */
	private function getProductCompositionOther(): \product\Product {

		$this->getProductComposition();

		return $this->once('productCompositionOther', fn() => $this->createProduct('Grand panier du décor', [
			'profile' => \product\Product::COMPOSITION,
			'compositionVisibility' => \product\Product::PRIVATE,
			'plant' => NULL,
			'unit' => NULL,
			'privatePrice' => 20.0,
			'pro' => FALSE,
			'proPrice' => NULL,
		]));

	}

	/** Les deux paniers du décor, du moins cher au plus cher. */
	private function getProductsComposition(): \Collection {

		$cProduct = new \Collection();

		foreach([$this->getProductComposition(), $this->getProductCompositionOther()] as $eProduct) {
			$cProduct[$eProduct['id']] = $eProduct;
		}

		return $cProduct;

	}

	/** La seconde structure du décor, avec ce que la création d'un produit et d'une vente y lit. */
	private function getStructureOther(): \structure\Structure {

		return $this->once('structureOther', function() {

			$eStructure = \structure\Structure::model()
				->select(\structure\Structure::getSelection())
				->whereId(\structure\FixtureLib::F2)
				->get();

			$this->assertTrue($eStructure->notEmpty(), 'le décor porte sa seconde structure');

			return $eStructure;

		});

	}

	/**
	 * Un produit de la seconde structure du décor. `ProductLib::create()` ne connecte pas la structure
	 * du produit : la ligne reste dans la transaction du test, qui ne couvre que la base commune.
	 */
	private function createProductOther(string $name, array $properties = []): \product\Product {

		$eProduct = new \product\Product($properties + [
			'structure' => $this->getStructureOther(),
			'status' => \product\Product::ACTIVE,
			'profile' => \product\Product::OTHER,
			'distribution' => \product\Product::PRODUCTION,
			'name' => $name,
			'unit' => NULL,
			'plant' => NULL,
			'variety' => NULL,
			'vat' => $this->getVat(),
			'organic' => \product\Product::NO,
			'qualities' => new \Set(),
			'private' => TRUE,
			'privatePrice' => 15.0,
			'privateStep' => NULL,
			'pro' => FALSE,
			'proPrice' => NULL,
			'proPackaging' => NULL,
		]);

		$this->inStructure($eProduct['structure'], fn() => \product\ProductLib::create($eProduct));

		return $eProduct;

	}

	/**
	 * Une composition de la seconde structure du décor, livrée le jour donné et sans suite. Elle est
	 * posée par `SaleLib::create()`, qui ne connecte pas la structure de la vente, et non par l'API,
	 * qui ne crée que pour la structure du jeton.
	 */
	private function createCompositionOther(string $deliveredAt): int {

		$eSale = new Sale([
			'structure' => $this->getStructureOther(),
			'profile' => Sale::COMPOSITION,
			'compositionOf' => $this->createProductOther('Panier de la seconde structure', ['profile' => \product\Product::COMPOSITION]),
			'customer' => new Customer(),
			'type' => Sale::PRIVATE,
			'taxes' => Sale::INCLUDING,
			'hasVat' => FALSE,
			'deliveredAt' => $deliveredAt,
		]);

		$this->inStructure($eSale['structure'], fn() => SaleLib::create($eSale));

		$this->assertTrue($eSale->offsetExists('id'), 'la composition de la seconde structure est créée');

		return $eSale['id'];

	}

	public function testGaugeWithoutValue(): void {

		$gauge = CompositionLib::getGauge(0.0, 20.0);

		$this->assertEquals(0.0, $gauge['inside']);
		$this->assertEquals(0.0, $gauge['over']);
		$this->assertEquals(66.67, $gauge['mark']);
		// Rien de composé : pas d'écart à afficher, et surtout pas « -100 % »
		$this->assertEquals(NULL, $gauge['variation']);

	}

	public function testGaugeUnderPrice(): void {

		$gauge = CompositionLib::getGauge(15.0, 20.0);

		$this->assertEquals(50.0, $gauge['inside']);
		$this->assertEquals(0.0, $gauge['over']);
		$this->assertEquals(-25, $gauge['variation']);

	}

	public function testGaugeOverPrice(): void {

		$gauge = CompositionLib::getGauge(22.93, 20.0);

		$this->assertEquals(66.67, $gauge['inside']);
		$this->assertEquals(9.77, $gauge['over']);
		$this->assertEquals(15, $gauge['variation']);

	}

	/** Un total négatif, que le pavé de l'étal atteint par ±, vide la barre au lieu de lui donner une largeur négative. */
	public function testGaugeNegative(): void {

		$gauge = CompositionLib::getGauge(-2.7, 20.0);

		$this->assertEquals(0.0, $gauge['inside']);
		$this->assertEquals(0.0, $gauge['over']);
		$this->assertEquals(NULL, $gauge['variation']);

	}

	/** Au-delà de l'échelle, la barre est pleine, mais l'écart dit toujours la vérité. */
	public function testGaugeBeyondScale(): void {

		$gauge = CompositionLib::getGauge(50.0, 20.0);

		$this->assertEquals(100.0, $gauge['inside'] + $gauge['over']);
		$this->assertEquals(150, $gauge['variation']);

	}

	/** Un panier sans prix pour ce type de vente : la valeur seule, sans barre. */
	public function testGaugeWithoutPrice(): void {

		$gauge = CompositionLib::getGauge(12.5, NULL);

		$this->assertEquals(12.5, $gauge['value']);
		$this->assertEquals(NULL, $gauge['price']);
		$this->assertEquals(NULL, $gauge['variation']);

	}

	/** La valeur d'une composition enregistrée se lit dans les taxes de la vente, et le prix dans son type. */
	public function testGaugeBySale(): void {

		$eProduct = new \product\Product(['privatePrice' => 20.0, 'proPrice' => 10.0]);

		$eSalePrivate = new Sale(['type' => Sale::PRIVATE, 'taxes' => Sale::INCLUDING, 'priceExcludingVat' => 19.0, 'priceIncludingVat' => 20.0]);
		$this->assertEquals(0, CompositionLib::getGaugeBySale($eSalePrivate, $eProduct)['variation']);

		$eSalePro = new Sale(['type' => Sale::PRO, 'taxes' => Sale::EXCLUDING, 'priceExcludingVat' => 12.0, 'priceIncludingVat' => 13.0]);
		$gauge = CompositionLib::getGaugeBySale($eSalePro, $eProduct);

		$this->assertEquals(12.0, $gauge['value']);
		$this->assertEquals(10.0, $gauge['price']);
		$this->assertEquals(20, $gauge['variation']);

	}

	public function testSlate(): void {

		$cProduct = $this->getProductsComposition();

		$deliveredAt = $this->getFreeDay();
		$deliveredAtOther = date('Y-m-d', strtotime($deliveredAt.' + 7 days'));

		$eProductItem = $this->getProduct();

		$ids = [];

		// Le premier panier porte deux fois le même produit, la seconde en un colis de 2 : 3 + 1 × 2
		$eProductDouble = $cProduct->first();

		foreach($cProduct as $eProduct) {
			$ids[$eProduct['id']] = $this->createComposition($eProduct, $deliveredAt, $eProductItem, ($eProduct->is($eProductDouble)) ? 2.0 : NULL);
		}

		// Une composition qui commence après ce jour-là : même cochée, elle ne monte pas sur l'ardoise
		$idOther = $this->createComposition($cProduct->first(), $deliveredAtOther, $eProductItem);

		$eSale = Sale::model()
			->select(['id', 'structure', 'deliveredAt'])
			->whereId(reset($ids))
			->get();

		$slate = CompositionLib::getSlate($eSale, array_merge(array_values($ids), [$idOther]));

		$idsSlate = $slate['cSale']->getIds();
		sort($idsSlate);
		$idsCreated = array_values($ids);
		sort($idsCreated);

		$this->assertEquals($idsCreated, $idsSlate);
		$this->assertFalse($slate['cSale']->offsetExists($idOther));

		// Du moins cher au plus cher
		$prices = $slate['cSale']->makeArray(fn($eSale) => CompositionLib::getPrice($eSale, $eSale['compositionOf']));
		$sorted = $prices;
		sort($sorted);
		$this->assertEquals($sorted, $prices);

		// Le même produit dans chaque panier : une seule ligne, une case par panier, colis compris
		$this->assertEquals(1, count($slate['lines']));

		$quantities = reset($slate['lines'])['quantities'];

		$this->assertEquals(count($ids), count($quantities));
		$this->assertEquals(5.0, $quantities[$ids[$eProductDouble['id']]]);
		$this->assertEquals(3.0, $quantities[$ids[$cProduct->last()['id']]]);

	}

	/** L'ardoise d'une structure ne montre jamais les paniers d'une autre, même en cours le même jour. */
	public function testSlateStaysInStructure(): void {

		$slate = $this->createRunningSlate();

		$idOther = $this->createCompositionOther($slate['day']);

		// Le contrôle sait trouver : la composition de l'autre structure est bien en cours ce jour-là
		$eSaleOther = new Sale(['structure' => $this->getStructureOther(), 'deliveredAt' => $slate['day']]);
		$this->assertTrue(CompositionLib::getSlateSales($eSaleOther)->offsetExists($idOther), 'La composition de la seconde structure est en cours le jour de l\'ardoise');

		$ids = CompositionLib::getSlateSales($slate['eSale'])->getIds();
		sort($ids);

		$expected = [$slate['idBefore'], $slate['idDay']];
		sort($expected);

		$this->assertEquals($expected, $ids);

	}

	/**
	 * « En cours » : une composition commencée avant le jour et sans suite y figure, une composition
	 * terminée la veille ou qui commence après n'y figure pas, et une composition d'un seul jour n'a
	 * pas de fin à afficher.
	 */
	public function testSlateRunning(): void {

		$slate = $this->createRunningSlate();

		$cSale = CompositionLib::getSlateSales($slate['eSale']);

		$this->assertTrue($cSale->offsetExists($slate['idBefore']), 'Composition commencée avant le jour et toujours en cours');
		$this->assertTrue($cSale->offsetExists($slate['idDay']));
		$this->assertFalse($cSale->offsetExists($slate['idEnded']), 'Composition terminée la veille');
		$this->assertFalse($cSale->offsetExists($slate['idAfter']), 'Composition qui commence le lendemain');
		$this->assertFalse($cSale->offsetExists($slate['idLater']), 'Composition qui commence une semaine après');

		$this->assertEquals(date('Y-m-d', strtotime($slate['day'].' + 6 days')), $cSale[$slate['idBefore']]['slatePeriodEnd']);
		$this->assertEquals(NULL, $cSale[$slate['idDay']]['slatePeriodEnd'], 'Une composition d\'un seul jour : pas de fin affichée');

	}

	/** Seul le serveur choisit : un id étranger, hors période ou mal formé est ignoré sans erreur. */
	public function testSlateRejectsForeignIds(): void {

		$slate = $this->createRunningSlate();

		$idForeign = $this->createCompositionOther($slate['day']);
		$idSale = $this->createSale()['id'];

		$ids = [(string)$slate['idDay'], (string)$idForeign, (string)$idSale, (string)$slate['idEnded'], $slate['idDay'].'";x', ['nested'], 'abc'];

		$this->assertEquals([$slate['idDay']], CompositionLib::getSlateSales($slate['eSale'], $ids)->getIds());

		$this->assertTrue(CompositionLib::getSlateSales($slate['eSale'], [])->empty());
		$this->assertTrue(CompositionLib::getSlateSales($slate['eSale'], [(string)$idForeign, (string)$idSale])->empty());
		$this->assertTrue(CompositionLib::getSlate($slate['eSale'], [(string)$idForeign])['cSale']->empty());

	}

	/** L'adresse que lit Puppeteer ne porte que des entiers retenus, aucun caractère de la valeur postée. */
	public function testSlateUrl(): void {

		$slate = $this->createRunningSlate();

		$ids = [(string)$slate['idBefore'], '1";x', '$(id)', $slate['idDay'].' ; touch /tmp/x', (string)$slate['idDay']];

		$url = CompositionLib::getSlateUrl($slate['eSale'], CompositionLib::getSlateSales($slate['eSale'], $ids));

		$expected = [$slate['idBefore'], $slate['idDay']];
		sort($expected);

		$this->assertEquals(1, preg_match('/^\/selling\/composition:getSlate\?id=([0-9]+)((?:&sales\[\]=[0-9]+)+)$/', $url, $match), $url);
		$this->assertEquals($slate['eSale']['id'], (int)$match[1]);

		preg_match_all('/sales\[\]=([0-9]+)/', $match[2], $sales);
		$found = array_map(intval(...), $sales[1]);
		sort($found);

		$this->assertEquals($expected, $found);

		// Une sélection entièrement piégée ne retient rien : la page refuse avant d'écrire une adresse
		$this->assertTrue(CompositionLib::getSlateSales($slate['eSale'], ['1";x', '$(id)'])->empty());

	}

	public function testFillSlate(): void {

		$eProduct = $this->getProductComposition();
		$eProductOther = $this->getProductCompositionOther();

		$eProductItem = $this->getProduct();

		$deliveredAtEmpty = $this->getFreeDay();
		$deliveredAtFull = date('Y-m-d', strtotime($deliveredAtEmpty.' + 7 days'));

		// Une composition vide, une autre garnie
		$idEmpty = $this->postComposition($eProduct, $deliveredAtEmpty, []);
		$idFull = $this->createComposition($eProduct, $deliveredAtFull, $eProductItem);

		$cSale = $this->getSalesForSlate([$idEmpty, $idFull]);
		CompositionLib::fillSlate($cSale);

		$this->assertFalse($cSale[$idEmpty]['hasSlate']);
		$this->assertFalse($cSale[$idEmpty]->acceptSlate());
		$this->assertTrue($cSale[$idFull]['hasSlate']);
		$this->assertTrue($cSale[$idFull]->acceptSlate());

		// Un panier garni le même jour ne donne pas d'ardoise à la composition vide
		$this->createComposition($eProductOther, $deliveredAtEmpty, $eProductItem);

		$cSale = $this->getSalesForSlate([$idEmpty]);
		CompositionLib::fillSlate($cSale);

		$this->assertFalse($cSale[$idEmpty]['hasSlate']);

		// Une vente ordinaire n'a jamais d'ardoise, sans rien à préparer
		$this->assertFalse(new Sale(['profile' => Sale::SALE])->acceptSlate());

	}

	/**
	 * Une vente sans TVA n'affiche ni HT ni TTC, dans le bloc de la valeur comme dans
	 * le pied du panneau (retour de recette du 2026-09-17), et sa valeur est le total de la vente.
	 */
	public function testValueWithoutVat(): void {

		$eProduct = new \product\Product(['privatePrice' => 12.0, 'proPrice' => NULL]);

		$render = function(bool $hasVat) use($eProduct): array {

			$eSale = new Sale([
				'profile' => Sale::COMPOSITION,
				'type' => Sale::PRIVATE,
				'hasVat' => $hasVat,
				'taxes' => Sale::INCLUDING,
				// Sans TVA, les articles portent un taux nul : les deux totaux sont égaux
				'priceExcludingVat' => $hasVat ? 12.32 : 13.0,
				'priceIncludingVat' => 13.0,
			]);

			$eSale['compositionGauge'] = CompositionLib::getGaugeBySale($eSale, $eProduct);

			return [
				$eSale['compositionGauge'],
				new CompositionUi()->getValue($eSale, 3),
				new CompositionUi()->getSubmit($eSale, new \util\FormUi(), 'Enregistrer')
			];

		};

		[$gauge, $value, $submit] = $render(FALSE);

		$this->assertEquals(13.0, $gauge['value']);
		$this->assertEquals(8, $gauge['variation']);

		foreach([$value, $submit] as $html) {
			$text = strip_tags($html);
			$this->assertFalse(str_contains($text, SaleUi::getTaxes(Sale::INCLUDING)) or str_contains($text, SaleUi::getTaxes(Sale::EXCLUDING)), $text);
		}

		[, $value, $submit] = $render(TRUE);

		$this->assertTrue(str_contains(strip_tags($value), SaleUi::getTaxes(Sale::INCLUDING)));
		$this->assertTrue(str_contains(strip_tags($submit), SaleUi::getTaxes(Sale::INCLUDING)));

	}

	/** Modifier le contenu remplace les articles, même quand la date ne change pas. */
	public function testUpdateContent(): void {

		[$eProduct, $cProductItem] = $this->getCompositionProducts(3);
		[$eItemA, $eItemB, $eItemC] = array_values(iterator_to_array($cProductItem));

		$id = $this->postComposition($eProduct, $this->getFreeDay(), [
			$this->getItem($eItemA, NULL, 3),
			$this->getItem($eItemB, NULL, 1)
		]);

		$fw = $this->postUpdate($id, [
			$this->getWebItem($eItemA, 5),
			$this->getWebItem($eItemC, 2)
		]);

		$this->assertTrue($fw->ok(), (string)$fw);
		$this->assertEquals([$eItemA['id'] => 5.0, $eItemC['id'] => 2.0], $this->getNumbers($id));

	}

	/** Tout décocher est refusé (décision du 2026-09-17) : la composition garde son contenu. */
	public function testUpdateContentRequired(): void {

		[$eProduct, $cProductItem] = $this->getCompositionProducts(1);

		$id = $this->postComposition($eProduct, $this->getFreeDay(), [$this->getItem($cProductItem->first(), NULL, 3)]);

		$fw = $this->postUpdate($id, []);

		$this->assertTrue($fw->has('Sale::productsList.required'));
		$this->assertEquals([$cProductItem->first()['id'] => 3.0], $this->getNumbers($id));

	}

	/** Une composition verrouillée ne construit pas la liste : un envoi forcé est ignoré. */
	public function testUpdateContentLocked(): void {

		[$eProduct, $cProductItem] = $this->getCompositionProducts(1);

		$eSale = SaleLib::getById($this->postComposition($eProduct, $this->getFreeDay(), [$this->getItem($cProductItem->first(), NULL, 3)]));

		// La date se recule après coup : l'API refuse de créer une composition aussi ancienne
		// (`compositionTooLate`), qui est précisément l'état que ce cas doit atteindre.
		$eSale['deliveredAt'] = date('Y-m-d', \Clock::shift('- '.(SellingSetting::COMPOSITION_LOCKED + 1).' days'));
		SaleLib::update($eSale, ['deliveredAt']);

		$before = $this->getNumbers($eSale['id']);
		$this->assertEquals([$cProductItem->first()['id'] => 3.0], $before);

		$eSaleFull = SaleLib::getById($eSale['id']);
		$this->assertFalse(in_array('productsList', SaleLib::getPropertiesUpdate()($eSaleFull)));

		$fw = $this->postUpdate($eSale['id'], [$this->getWebItem($cProductItem->first(), 9)]);

		$this->assertTrue($fw->ok(), (string)$fw);
		$this->assertEquals($before, $this->getNumbers($eSale['id']));

	}

	/** L'API garde son chemin : le PATCH d'une composition n'exige pas la liste. */
	public function testUpdateContentNotInApi(): void {

		[$eProduct, $cProductItem] = $this->getCompositionProducts(1);

		$id = $this->postComposition($eProduct, $this->getFreeDay(), [$this->getItem($cProductItem->first(), NULL, 3)]);

		$eSale = SaleLib::getById($id);

		$this->assertTrue(in_array('productsList', SaleLib::getPropertiesUpdate()($eSale)));
		$this->assertFalse(in_array('productsList', SaleLib::getPropertiesUpdate('api')($eSale)));
		$this->assertFalse(in_array('source', SaleLib::getPropertiesUpdate('api')($eSale)));

	}

	/** Un produit supprimé depuis reste dans la composition qu'on enregistre sans y toucher (décision du 2026-09-17). */
	public function testUpdateContentKeepsDeletedProduct(): void {

		[$eProduct, $cProductItem] = $this->getCompositionProducts(2);
		[$eItemKept, $eItemDeleted] = array_values(iterator_to_array($cProductItem));

		$id = $this->postComposition($eProduct, $this->getFreeDay(), [
			$this->getItem($eItemKept, NULL, 1),
			$this->getItem($eItemDeleted, NULL, 2)
		]);

		\product\ProductLib::delete(\product\ProductLib::getById($eItemDeleted['id']));
		$this->assertEquals(\product\Product::DELETED, \product\ProductLib::getById($eItemDeleted['id'])['status']);

		$fw = $this->postUpdate($id, [
			$this->getWebItem($eItemKept, 1),
			$this->getWebItem($eItemDeleted, 2)
		]);

		$this->assertTrue($fw->ok(), (string)$fw);
		$this->assertEquals([$eItemKept['id'] => 1.0, $eItemDeleted['id'] => 2.0], $this->getNumbers($id));

		// Une autre composition, qui ne le porte pas, ne peut pas le recevoir
		$idOther = $this->postComposition($eProduct, date('Y-m-d', strtotime($this->getFreeDay().' + 7 days')), [
			$this->getItem($eItemKept, NULL, 1)
		]);

		$fw = $this->postUpdate($idOther, [
			$this->getWebItem($eItemKept, 1),
			$this->getWebItem($eItemDeleted, 2)
		]);

		$this->assertTrue($fw->has('Item::product.loaded'), (string)$fw);
		$this->assertEquals([$eItemKept['id'] => 1.0], $this->getNumbers($idOther));

		// Un produit d'une autre structure reste refusé, même quand l'id est posté à la main
		$eProductForeign = $this->createProductOther('Produit de la seconde structure');

		$fw = $this->postUpdate($id, [
			$this->getWebItem($eItemKept, 1),
			['product' => $eProductForeign['id']] + $this->getWebItem($eItemKept, 1)
		]);

		$this->assertTrue($fw->has('Item::product.loaded'), (string)$fw);

	}

	/**
	 * Le panneau de modification : les lignes enregistrées sont au bon, gardent l'unité de l'article
	 * quand le produit en a changé, et disent pourquoi leur produit n'est plus proposé.
	 */
	public function testUpdatePanel(): void {

		[$eProduct, $cProductItem] = $this->getCompositionProducts(2);
		[$eItemUnit, $eItemInactive] = array_values(iterator_to_array($cProductItem));

		$id = $this->postComposition($eProduct, $this->getFreeDay(), [
			$this->getItem($eItemUnit, NULL, 1),
			$this->getItem($eItemInactive, NULL, 2)
		]);

		$eProductUnit = \product\ProductLib::getById($eItemUnit['id']);
		$unitBefore = $eProductUnit['unit']['id'];

		$eProductUnit['unit'] = $this->getUnitPiece();
		$this->assertTrue($eProductUnit['unit']['id'] !== $unitBefore, 'le produit change d\'unité');
		\product\ProductLib::update($eProductUnit, ['unit']);

		$eProductInactive = \product\ProductLib::getById($eItemInactive['id']);
		$eProductInactive['status'] = \product\Product::INACTIVE;
		\product\ProductLib::update($eProductInactive, ['status']);

		$eSale = SaleLib::getById($id);
		$eSale['cPoint'] = new \Collection();
		$eSale['compositionOf'] = \product\ProductLib::getCompositionById($eSale['compositionOf']);
		$eSale['cProduct'] = SaleLib::getForSale($eSale, excludeComposition: TRUE);
		$eSale['cCategory'] = \product\CategoryLib::getByStructure($eSale['structure'], index: 'id');
		$eSale['cCatalogSearch'] = new \Collection();
		ItemLib::generateItemsByCustomer($eSale['cProduct'], $eSale['customer'], $eSale);
		CompositionLib::fillForUpdate($eSale);
		ItemLib::fillSold($eSale);
		$eSale['compositionReturns'] = CompositionLib::getReturns($eSale);

		$this->assertTrue($eSale['cProduct']->offsetExists($eItemInactive['id']), 'Le produit désactivé reste dans la grille');

		$eUserInitial = \main\MainSetting::$onlineUser;
		\main\MainSetting::$onlineUser = $this->getAdmin();

		try {
			$html = new SaleUi()->update($eSale)->body;
		} finally {
			\main\MainSetting::$onlineUser = $eUserInitial;
		}

		// libxml ne connaît pas les balises HTML5 (svg, use) et le signale sans que cela touche la lecture
		$document = new \DOMDocument();
		$errors = libxml_use_internal_errors(TRUE);
		$document->loadHTML('<?xml encoding="utf-8"?>'.$html);
		libxml_clear_errors();
		libxml_use_internal_errors($errors);
		$xpath = new \DOMXPath($document);

		// L'étal ouvre le bon d'une composition enregistrée avec une ligne par article
		$row = fn(int $productId) => $xpath->query('//div[@id="stall-rows"]/div[@id="stall-row-'.$productId.'"]')->item(0);
		$this->assertTrue($row($eItemUnit['id']) !== NULL);
		$this->assertTrue($row($eItemInactive['id']) !== NULL);

		// Une ligne du bon à l'ouverture porte ses champs hors gabarit : ils partent avec le formulaire. Sa carte garde
		// un gabarit, que `SellingStall.add()` ne recopie pas tant que la ligne est au bon.
		// libxml ne connaît pas <template> et en lit le contenu comme des enfants ordinaires, d'où l'axe ancestor.
		foreach([$eItemUnit['id'], $eItemInactive['id']] as $productId) {
			$this->assertEquals(1, $xpath->query('//input[starts-with(@name, "number['.$productId.']")][not(ancestor::template)]')->length, 'Les champs de la ligne au bon '.$productId.' sont hors gabarit');
		}

		$this->assertTrue($xpath->query('//input[starts-with(@name, "number[")][ancestor::template]')->length > 0, 'Les produits hors du bon gardent leurs champs dans leur gabarit');

		$unit = $xpath->query('//div[@id="stall-rows"]//input[@name="unit['.$eItemUnit['id'].']"]')->item(0);
		$this->assertEquals((string)$unitBefore, $unit->getAttribute('value'), 'L\'unité reste celle de l\'article');

		$number = $xpath->query('//div[@id="stall-rows"]//input[starts-with(@name, "number['.$eItemInactive['id'].']")]')->item(0);
		$this->assertEquals(2.0, (float)$number->getAttribute('value'), 'La quantité reprend celle de l\'article');

		$this->assertEquals(1, $xpath->query('//span[@class="badge badge-long"]')->length, 'Seule la carte du produit désactivé dit pourquoi il n\'est plus proposé');

	}

	/**
	 * Le retour des espèces sur sept compositions d'un même panier, la dernière ouverte : six précédentes,
	 * dont les cinq dernières font les cases et la plus ancienne ne donne plus qu'une date.
	 */
	public function testReturns(): void {

		[$eProduct, $products] = $this->createReturnsHistory();
		[$day, $ids] = [$products['day'], $products['ids']];

		$eSale = $this->getSaleForReturns($ids[6], $products['cProduct']);

		$returns = CompositionLib::getReturns($eSale);

		// Les dates des cases, de la plus ancienne à la plus récente, que la tête de leur colonne reprend à ses deux bouts
		$dates = array_map(fn(int $rank) => date('Y-m-d', strtotime($day.' + '.(7 * $rank).' days')), [1, 2, 3, 4, 5]);

		// L'espèce est portée par un autre produit que celui composé : c'est l'espèce qui revient, à sa couleur
		$this->assertEquals(['in' => [TRUE, TRUE, FALSE, TRUE, TRUE], 'dates' => $dates, 'last' => NULL, 'lastDistant' => FALSE, 'name' => $products['names']['twice'], 'color' => $products['colorTwice']], $returns[$products['plantTwice']]);
		// Absente des cinq dernières, présente dans la plus ancienne : sa date
		$this->assertEquals(['in' => [FALSE, FALSE, FALSE, FALSE, FALSE], 'dates' => $dates, 'last' => $day, 'lastDistant' => FALSE, 'name' => $products['names']['old'], 'color' => '#373737'], $returns[$products['plantOld']]);
		// Jamais composée
		$this->assertEquals(['in' => [FALSE, FALSE, FALSE, FALSE, FALSE], 'dates' => $dates, 'last' => NULL, 'lastDistant' => FALSE, 'name' => $products['names']['never'], 'color' => '#373737'], $returns[$products['plantNever']]);
		// Le produit sans espèce a ses cases, relevées sur lui seul et sans couleur : composé à D + 14 et D + 21
		$this->assertEquals(['in' => [FALSE, TRUE, TRUE, FALSE, FALSE], 'dates' => $dates, 'last' => NULL, 'lastDistant' => FALSE, 'name' => $products['names']['without'], 'color' => NULL], $returns[$products['withoutPlant']]);
		$this->assertEquals(4, count($returns));

	}

	/** Une composition neuve pour demain regarde les compositions jusqu'à aujourd'hui compris, jamais une composition à venir. */
	public function testReturnsNew(): void {

		// Sept compositions jusqu'à aujourd'hui compris, tous les quatre jours : une composition ne se pose pas au-delà de 30 jours en arrière
		$day = date('Y-m-d', strtotime(\Clock::date().' - 24 days'));

		[$eProduct, $products] = $this->createReturnsHistory($day, 4);

		// Une composition à venir porte l'espèce « ancienne » : si elle entrait dans les cases, cette espèce y serait
		$this->postComposition($eProduct, date('Y-m-d', strtotime(\Clock::date().' + 7 days')), [$this->getItem($products['eProductOld'], NULL, 1)]);

		$eSale = new Sale([
			'structure' => $this->eStructure,
			'compositionOf' => $eProduct,
			'cProduct' => $products['cProduct'],
			'deliveredAt' => date('Y-m-d', strtotime(\Clock::date().' + 1 day'))
		]);

		$returns = CompositionLib::getReturns($eSale);

		$this->assertEquals([TRUE, FALSE, TRUE, TRUE, TRUE], $returns[$products['plantTwice']]['in']);
		$this->assertEquals([FALSE, FALSE, FALSE, FALSE, FALSE], $returns[$products['plantOld']]['in'], 'Une composition à venir n\'entre pas dans les cases');
		$this->assertEquals($day, $returns[$products['plantOld']]['last'], 'Une composition à venir n\'entre pas dans la date du dernier passage');

	}

	/**
	 * Une composition neuve dont le formulaire propose une date regarde les compositions d'avant cette date, celle du
	 * jour même exclue, comme une composition posée (retour du 2026-12-06). Chaque case dit au survol sa composition et
	 * ce qu'elle suit, et le produit sans espèce prend l'indigo de la commercialisation, pas le gris d'une absence.
	 */
	public function testReturnsNewAtFormDate(): void {

		[$eProduct, $products] = $this->createReturnsHistory();
		[$day, $ids] = [$products['day'], $products['ids']];

		$eSale = new Sale([
			'structure' => $this->eStructure,
			'compositionOf' => $eProduct,
			'cProduct' => $products['cProduct'],
			'deliveredAt' => date('Y-m-d', strtotime($day.' + 21 days'))
		]);

		$returns = CompositionLib::getReturns($eSale);

		$this->assertEquals([$day, date('Y-m-d', strtotime($day.' + 7 days')), date('Y-m-d', strtotime($day.' + 14 days'))], $returns[$products['plantTwice']]['dates'], 'Les trois compositions d\'avant la date du formulaire, sans celle du jour même');
		$this->assertEquals($returns, CompositionLib::getReturns($this->getSaleForReturns($ids[3], $products['cProduct'])), 'Comme la composition posée à cette date');

		$boxes = ItemUi::getReturnBoxes($returns[$products['withoutPlant']]);

		$this->assertTrue(str_contains($boxes, 'data-tooltip="'.s("Composition du {date} sans {name}", ['date' => \util\DateUi::numeric($day, \util\DateUi::DAY_MONTH), 'name' => $products['names']['without']]).'"'));
		$this->assertTrue(str_contains($boxes, '--util-dot: var(--commercialisation); --util-tooltip: var(--commercialisation); --util-tooltip-ink: white" data-tooltip="'.s("Composition du {date} avec {name}", ['date' => \util\DateUi::numeric(date('Y-m-d', strtotime($day.' + 14 days')), \util\DateUi::DAY_MONTH), 'name' => $products['names']['without']]).'"'));

	}

	/** Au-delà d'un an glissant, la date du dernier passage porte son année. */
	public function testReturnsDistant(): void {

		$this->assertFalse(CompositionLib::isDistant(NULL));
		$this->assertFalse(CompositionLib::isDistant(\Clock::date()));
		$this->assertFalse(CompositionLib::isDistant(date('Y-m-d', strtotime(\Clock::date().' - 1 year'))), 'Un an jour pour jour : encore sans année');
		$this->assertTrue(CompositionLib::isDistant(date('Y-m-d', strtotime(\Clock::date().' - 1 year - 1 day'))), 'Un an et un jour : avec l\'année');

	}

	/** Moins de cinq compositions précédentes : autant de cases que de compositions, et sans précédente, rien. */
	public function testReturnsFew(): void {

		[$eProduct, $products] = $this->createReturnsHistory();
		$ids = $products['ids'];

		$returns = CompositionLib::getReturns($this->getSaleForReturns($ids[2], $products['cProduct']));

		$dates = [$products['day'], date('Y-m-d', strtotime($products['day'].' + 7 days'))];

		$this->assertEquals([FALSE, TRUE], $returns[$products['plantTwice']]['in']);
		$this->assertEquals([TRUE, FALSE], $returns[$products['plantOld']]['in']);
		$this->assertEquals([NULL, $dates], [$returns[$products['plantOld']]['last'], $returns[$products['plantOld']]['dates']]);
		// Le produit sans espèce n'est entré qu'à D + 14 : jamais dans ces deux compositions
		$this->assertEquals([[FALSE, FALSE], NULL], [$returns[$products['withoutPlant']]['in'], $returns[$products['withoutPlant']]['last']]);

		$this->assertEquals([], CompositionLib::getReturns($this->getSaleForReturns($ids[0], $products['cProduct'])));

	}

	/**
	 * Sept compositions d'un même panier, une tous les $step jours (une semaine par défaut) à partir du
	 * jour D donné, ou d'un jour libre, ici avec une semaine :
	 *  - D : le produit de l'espèce « ancienne » ;
	 *  - D + 7, D + 14, D + 28, D + 35, D + 42 : un premier produit de l'espèce « deux fois » ;
	 *  - D + 21 : le produit sans espèce seul.
	 * La liste proposée porte le second produit de l'espèce « deux fois », jamais composé, le produit de
	 * l'espèce « ancienne », celui d'une espèce jamais composée et le produit sans espèce.
	 *
	 * Le panier est créé par l'API et n'a d'autre historique que celui-ci ; les espèces et leurs
	 * produits sont posés pour l'occasion.
	 */
	private function createReturnsHistory(?string $day = NULL, int $step = 7): array {

		$create = $this->callApi('POST', 'product', body: [
			'unit' => NULL, 'name' => 'Test panier des retours', 'category' => NULL, 'profile' => \product\Product::COMPOSITION,
			'reference' => NULL, 'compositionVisibility' => \product\Product::PRIVATE, 'plant' => NULL,
			'variety' => NULL, 'packaging' => NULL, 'ingredients' => NULL,
			'frozen' => NULL, 'allergens' => NULL, 'distribution' => 'production', 'origin' => NULL,
			'additional' => NULL, 'description' => NULL, 'organic' => 'no', 'qualities' => [],
			'duplicateOf' => NULL, 'pro' => FALSE, 'private' => TRUE, 'proOrPrivate' => NULL,
			'proPrice' => NULL, 'proPriceDiscount' => NULL, 'proPackaging' => NULL, 'privatePrice' => 20.0,
			'privatePriceDiscount' => NULL, 'vat' => 'FR_VAT_NORMAL', 'proOrPrivatePrice' => NULL,
			'proAccountNumber' => NULL, 'privateAccountNumber' => NULL
		]);

		$this->assertEquals(201, $create['status'], json_encode($create['body']));

		$eProduct = \product\Product::model()
			->select(['id', 'private', 'pro'])
			->whereId($create['body']['id'])
			->get();

		$eProductTwiceComposed = $this->createProduct('Courgette jaune du décor');
		$eProductTwiceOffered = $this->createProduct('Courgette ronde du décor');
		$eProductOld = $this->createProduct('Panais du décor', ['plant' => $this->createPlant('Panais du décor')]);
		$eProductNever = $this->createProduct('Navet du décor', ['plant' => $this->createPlant('Navet du décor')]);
		$eProductWithoutPlant = $this->createProduct('Confiture du décor', ['profile' => \product\Product::OTHER, 'plant' => NULL]);

		$day ??= $this->getFreeDay();
		$date = fn(int $rank) => date('Y-m-d', strtotime($day.' + '.($step * $rank).' days'));

		$ids = [];
		$ids[] = $this->postComposition($eProduct, $date(0), [$this->getItem($eProductOld, NULL, 1)]);
		$ids[] = $this->postComposition($eProduct, $date(1), [$this->getItem($eProductTwiceComposed, NULL, 1)]);
		$ids[] = $this->postComposition($eProduct, $date(2), [$this->getItem($eProductTwiceComposed, NULL, 1), $this->getItem($eProductWithoutPlant, NULL, 1)]);
		$ids[] = $this->postComposition($eProduct, $date(3), [$this->getItem($eProductWithoutPlant, NULL, 1)]);
		$ids[] = $this->postComposition($eProduct, $date(4), [$this->getItem($eProductTwiceComposed, NULL, 1)]);
		$ids[] = $this->postComposition($eProduct, $date(5), [$this->getItem($eProductTwiceComposed, NULL, 1)]);
		$ids[] = $this->postComposition($eProduct, $date(6), [$this->getItem($eProductTwiceComposed, NULL, 1)]);

		$cProduct = new \Collection();

		foreach([$eProductTwiceOffered, $eProductOld, $eProductNever, $eProductWithoutPlant] as $eProductOffered) {
			$cProduct[$eProductOffered['id']] = $eProductOffered;
		}

		return [$eProduct, [
			'day' => $day,
			'ids' => $ids,
			'cProduct' => $cProduct,
			'plantTwice' => $eProductTwiceOffered['id'],
			'plantOld' => $eProductOld['id'],
			'eProductOld' => $eProductOld,
			'plantNever' => $eProductNever['id'],
			'withoutPlant' => $eProductWithoutPlant['id'],
			'colorTwice' => \plant\Plant::model()->whereId($eProductTwiceOffered['plant'])->getValue('color'),
			// Les noms que les cases suivent : l'espèce, ou le produit sans espèce
			'names' => [
				'twice' => \plant\Plant::model()->whereId($eProductTwiceOffered['plant'])->getValue('name'),
				'old' => \plant\Plant::model()->whereId($eProductOld['plant'])->getValue('name'),
				'never' => \plant\Plant::model()->whereId($eProductNever['plant'])->getValue('name'),
				'without' => $eProductWithoutPlant['name']
			]
		]];

	}

	private function getSaleForReturns(int $id, \Collection $cProduct): Sale {

		$eSale = Sale::model()
			->select(['id', 'structure', 'compositionOf', 'deliveredAt'])
			->whereId($id)
			->get();

		$eSale['cProduct'] = $cProduct;

		return $eSale;

	}

	/** Une espèce propre à la structure, posée comme celle du décor. */
	private function createPlant(string $name): \plant\Plant {

		$ePlant = new \plant\Plant([
			'structure' => $this->eStructure,
			'name' => $name.' '.uniqid(),
			'reference' => new \plant\Plant(),
			'cycle' => \plant\Plant::ANNUAL,
			'family' => new \reference\PlantFamily(),
			'color' => '#373737',
		]);

		\plant\PlantLib::create($ePlant);

		return $ePlant;

	}

	/** Le panier du décor et $count de ses produits au kilo, trois au plus, dans leur ordre de création. */
	private function getCompositionProducts(int $count): array {

		$cProductItem = new \Collection();

		foreach(array_slice([$this->getProduct(), $this->getProductOther(), $this->getProductThird()], 0, $count) as $eProductItem) {
			$cProductItem[$eProductItem['id']] = $eProductItem;
		}

		$this->assertEquals($count, $cProductItem->count(), 'le décor porte '.$count.' produits à composer');

		return [$this->getProductComposition(), $cProductItem];

	}

	private function getFreeDay(): string {

		$last = Sale::model()
			->select(['last' => new \Sql('MAX(deliveredAt)')])
			->whereStructure($this->eStructure)
			->whereProfile(Sale::COMPOSITION)
			->get()['last'];

		return date('Y-m-d', strtotime(max($last, date('Y-m-d')).' + 7 days'));

	}

	/** Le geste web : la page `sale:doUpdate`, sans le contrôle d'accès, qui ne dépend pas de ce chantier. */
	private function postUpdate(int $id, array $lines): \FailWatch {

		$eSale = SaleLib::getById($id);

		$input = [
			'deliveredAt' => $eSale['deliveredAt'],
			'comment' => $eSale['comment']
		];

		foreach($lines as $position => $line) {
			foreach($line as $property => $value) {
				$input[$property][$position] = $value;
			}
		}

		// Les unités de la structure ne se relisent que pour un de ses membres, comme sur le web
		$this->setAdminOnline();

		$fw = new \FailWatch();

		$properties = SaleLib::getPropertiesUpdate()($eSale);
		$eSale->build($properties, $input, new \PropertyList('update'));

		if($fw->ok()) {
			SaleLib::update($eSale, $properties);
		}

		return $fw;

	}

	private function getWebItem(\product\Product $eProductItem, float $number): array {

		$eProductItem = \product\ProductLib::getById($eProductItem['id']);

		return [
			'product' => $eProductItem['id'],
			'name' => $eProductItem['name'],
			'unit' => $eProductItem['unit']->empty() ? '' : $eProductItem['unit']['id'],
			'organic' => Item::NO,
			'qualities' => [],
			'locked' => Item::PRICE,
			'packaging' => '',
			'unitPrice' => 2.0,
			'number' => $number,
			'price' => 2.0 * $number,
			'vatRate' => 5.5
		];

	}

	/** Les quantités d'une vente, par produit. */
	private function getNumbers(int $id): array {

		$numbers = [];

		foreach(Item::model()->select(['product', 'number'])->whereSale($id)->sort(['product' => SORT_ASC])->getCollection() as $eItem) {
			$numbers[$eItem['product']['id']] = (float)$eItem['number'];
		}

		return $numbers;

	}

	/**
	 * Deux paniers autour d'un jour D libre : le premier composé à D − 3 sans suite jusqu'à D + 7, le
	 * second composé à D − 3, à D, puis à D + 1. La composition ouverte est celle du second à D.
	 */
	private function createRunningSlate(): array {

		$cProduct = $this->getProductsComposition();

		$eProductItem = $this->getProduct();

		$day = $this->getFreeDay();
		$date = fn(int $days) => date('Y-m-d', strtotime($day.' '.($days < 0 ? '- '.abs($days) : '+ '.$days).' days'));

		$ids = [
			'idBefore' => $this->createComposition($cProduct->first(), $date(-3), $eProductItem),
			'idLater' => $this->createComposition($cProduct->first(), $date(7), $eProductItem),
			'idEnded' => $this->createComposition($cProduct->last(), $date(-3), $eProductItem),
			'idDay' => $this->createComposition($cProduct->last(), $day, $eProductItem),
			'idAfter' => $this->createComposition($cProduct->last(), $date(1), $eProductItem),
		];

		$eSale = Sale::model()
			->select(['id', 'structure', 'deliveredAt'])
			->whereId($ids['idDay'])
			->get();

		return $ids + ['day' => $day, 'eSale' => $eSale];

	}

	private function getSalesForSlate(array $ids): \Collection {

		return Sale::model()
			->select(['id', 'structure', 'profile', 'deliveredAt'])
			->whereId('IN', $ids)
			->getCollection(NULL, NULL, 'id');

	}

	/** Une composition d'une ligne, ou de deux lignes du même produit quand $packaging est donné (1 colis de $packaging). */
	private function createComposition(\product\Product $eProduct, string $deliveredAt, \product\Product $eProductItem, ?float $packaging = NULL): int {

		$productsList = [$this->getItem($eProductItem, NULL, 3)];

		if($packaging !== NULL) {
			$productsList[] = $this->getItem($eProductItem, $packaging, 1);
		}

		return $this->postComposition($eProduct, $deliveredAt, $productsList);

	}

	private function postComposition(\product\Product $eProduct, string $deliveredAt, array $productsList): int {

		$response = $this->callApi('POST', 'composition', body: [
			'product' => $eProduct['id'],
			'deliveredAt' => $deliveredAt,
			'productsList' => $productsList
		]);

		$this->assertEquals(201, $response['status'], json_encode($response['body']));

		return $response['body']['id'];

	}

	private function getItem(\product\Product $eProductItem, ?float $packaging, float $number): array {

		return [
			'product' => $eProductItem['id'],
			'nature' => Item::GOOD,
			'organic' => Item::NO,
			'qualities' => [],
			'name' => NULL,
			'packaging' => $packaging,
			'locked' => Item::PRICE,
			'unit' => NULL,
			'unitPrice' => 2.0,
			'unitPriceInitial' => NULL,
			'number' => $number,
			'price' => NULL,
			'vatRate' => 5.5
		];

	}

}
?>
