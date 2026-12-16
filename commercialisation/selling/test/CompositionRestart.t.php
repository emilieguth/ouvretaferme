<?php
namespace selling;

/**
 * Une composition neuve repart d'une autre (chantier panier, lots C1 et C2, menu « Repartir de » refait le
 * 2026-12-06) : une composition du panier à deux semaines près cette année ou l'année précédente, celle
 * d'un autre panier à deux semaines près, ou rien, au tarif du jour ; et le poids que le pied du panneau
 * additionne.
 *
 * Ce que ce fichier garde :
 *  - les **compositions proposées** sont celles à `CompositionLib::RESTART_DAYS` jours près, bornes
 *    comprises, du panier cette année et l'année précédente, et des autres paniers actifs ; la
 *    composition du panier le jour même, celle qu'on prépare, ne se propose pas ;
 *  - la **reprise** ne prend que la quantité, telle quelle même depuis un autre panier : le prix est
 *    celui du jour, et un produit qui n'est plus proposé ne revient pas ;
 *  - une composition **hors de ces listes** ne se reprend pas ;
 *  - la **prochaine livraison** est la première vente confirmée du panier, après la dernière
 *    composition déjà posée ;
 *  - le **poids** d'une unité de produit est exact pour une unité de poids, estimé pour une botte ou
 *    une pièce, inconnu ailleurs.
 *
 * Les paniers et leurs compositions sont créés dans la transaction de la méthode, les compositions
 * par l'API, le geste réel, sous une horloge figée.
 *
 * Isolation : une transaction par méthode, annulée en tearDown().
 *
 * Lancement : dev/test package=selling file=CompositionRestart
 */
class CompositionRestartTest extends StallFixtureTest {

	const DAY = '2031-03-05';

	/** Une composition du panier, au tarif du jour : la quantité reprise, le prix d'aujourd'hui. */
	public function testRestartSale(): void {

		$this->setClock(self::DAY.' 10:00:00');

		$eProductComposition = $this->createComposition('Panier repris', 15.0);
		$eProduct = $this->createProduct('Poireau repris', ['privatePrice' => 2.0]);
		$eProductGone = $this->createProduct('Radis plus proposé', ['privatePrice' => 1.0]);

		$id = $this->postComposition($eProductComposition, $this->getDay(-10), [
			$this->getLine($eProduct, 1.5, 2.0),
			$this->getLine($eProductGone, 2.0, 1.0)
		]);

		$this->inStructure($this->eStructure, function() use($eProduct, $eProductGone) {

			$eProduct['privatePrice'] = 3.0;
			\product\ProductLib::update($eProduct, ['privatePrice']);

			$eProductGone['status'] = \product\Product::INACTIVE;
			\product\ProductLib::update($eProductGone, ['status']);

		});

		$eSale = $this->prepareCompositionCreate($eProductComposition);

		$this->assertEquals('empty', $eSale['compositionFrom'], 'sans geste, une composition neuve part vide');
		$this->assertEquals(self::DAY, $eSale['deliveredAt'], 'sans vente à venir, la composition est pour aujourd\'hui');
		$this->assertEquals([$id], $eSale['cSaleThisYear']->getIds());

		$this->restart($eSale, 'sale', $id);

		$this->assertEquals('sale', $eSale['compositionFrom']);
		$this->assertEquals($id, $eSale['eSaleFrom']['id']);

		$eProductRestart = $eSale['cProduct'][$eProduct['id']];

		$this->assertTrue($eProductRestart['checked'] ?? FALSE, 'le poireau revient dans le bon');
		$this->assertEquals(1.5, $eProductRestart['item']['number']);
		$this->assertEquals(3.0, $eProductRestart['item']['unitPrice'], 'au tarif du jour, pas à celui de la composition reprise');
		$this->assertEquals(4.5, $eSale['compositionGauge']['value']);
		$this->assertFalse($eSale['cProduct']->offsetExists($eProductGone['id']), 'un produit désactivé ne revient pas');

	}

	/**
	 * Ce que « Repartir de » propose : à quatorze jours près, bornes comprises, autour du jour de la
	 * composition cette année et un an plus tôt pour le panier, autour du jour pour les autres paniers
	 * actifs. La composition du panier ce jour-là, celle qu'on prépare, ne se propose pas.
	 */
	public function testRestartSources(): void {

		$eProductComposition = $this->createComposition('Panier des sources', 15.0);
		$eProductOther = $this->createComposition('Autre panier des sources', 22.0);
		$eProductInactive = $this->createComposition('Panier arrêté des sources', 12.0);
		$eProduct = $this->createProduct('Chou des sources', ['privatePrice' => 2.0]);

		$lastYear = date('Y-m-d', strtotime(self::DAY.' - 1 year'));
		$lastYearDay = fn(int $days) => date('Y-m-d', strtotime($lastYear.' '.(($days < 0) ? '- '.abs($days) : '+ '.$days).' days'));

		$post = function(\product\Product $eProductBasket, string $date, float $number) use($eProduct): int {
			$this->setClock($date.' 10:00:00');
			return $this->postComposition($eProductBasket, $date, [$this->getLine($eProduct, $number, 2.0)]);
		};

		$idOut15 = $post($eProductComposition, $this->getDay(-15), 1.0);
		$id14 = $post($eProductComposition, $this->getDay(-14), 1.0);
		$id13 = $post($eProductComposition, $this->getDay(-13), 1.0);
		$idToday = $post($eProductComposition, self::DAY, 1.0);
		$idAfter14 = $post($eProductComposition, $this->getDay(14), 1.0);
		$idAfter15 = $post($eProductComposition, $this->getDay(15), 1.0);

		$idLastYear14 = $post($eProductComposition, $lastYearDay(-14), 4.0);
		$idLastYear = $post($eProductComposition, $lastYear, 4.0);
		$idLastYearOut = $post($eProductComposition, $lastYearDay(15), 4.0);

		$idOther = $post($eProductOther, $this->getDay(-7), 2.5);
		$idOtherOut = $post($eProductOther, $this->getDay(-20), 2.5);
		$idInactive = $post($eProductInactive, $this->getDay(-7), 1.0);

		$this->inStructure($this->eStructure, function() use($eProductInactive) {
			$eProductInactive['status'] = \product\Product::INACTIVE;
			\product\ProductLib::update($eProductInactive, ['status']);
		});

		$this->setClock(self::DAY.' 10:00:00');

		$eSale = $this->prepareCompositionCreate($eProductComposition);
		$this->restart($eSale, 'empty', 0, self::DAY);

		$this->assertEquals([$id14, $id13, $idAfter14], $eSale['cSaleThisYear']->getIds(), '14 et 13 jours avant, 14 jours après ; ni 15 jours de part et d\'autre, ni celle du jour');
		$this->assertEquals([$idLastYear14, $idLastYear], $eSale['cSaleLastYear']->getIds(), 'un an plus tôt, à quatorze jours près');
		$this->assertEquals([$idOther], $eSale['cSaleOther']->getIds(), 'ni un autre panier trop loin, ni un panier arrêté');
		$this->assertEquals('Autre panier des sources', $eSale['cSaleOther'][$idOther]['compositionOf']['name'], 'le menu nomme l\'autre panier');

		foreach([$idOut15, $idToday, $idAfter15, $idLastYearOut, $idOtherOut, $idInactive] as $id) {
			$this->restart($eSale, 'sale', $id, self::DAY);
			$this->assertEquals('empty', $eSale['compositionFrom'], 'une composition que le menu ne propose pas ne se reprend pas');
		}

		$this->restart($eSale, 'sale', $idLastYear, self::DAY);

		$this->assertEquals('sale', $eSale['compositionFrom']);
		$this->assertEquals(4.0, $eSale['cProduct'][$eProduct['id']]['item']['number'], 'la composition de l\'année précédente');

	}

	/**
	 * Un autre panier, ses quantités telles quelles : ni prorata ni arrondi, c'est au producteur
	 * d'ajuster. Un panier plus cher se propose comme un moins cher.
	 */
	public function testRestartOtherBasket(): void {

		$this->setClock(self::DAY.' 10:00:00');

		$eProductSimple = $this->createComposition('Panier simple d\'à côté', 15.0);
		$eProductFamily = $this->createComposition('Panier familial d\'à côté', 22.0);

		$eProductKg = $this->createProduct('Carotte d\'à côté', ['privatePrice' => 3.0]);
		$eProductTiny = $this->createProduct('Persil d\'à côté', ['privatePrice' => 20.0]);
		$eProductPiece = $this->createProductPiece('Salade d\'à côté', 1.0);

		$idSimple = $this->postComposition($eProductSimple, $this->getDay(-7), [
			$this->getLine($eProductKg, 0.6, 3.0),
			$this->getLine($eProductTiny, 0.02, 20.0),
			$this->getLine($eProductPiece, 3.0, 1.0)
		]);

		$idFamily = $this->postComposition($eProductFamily, $this->getDay(-7), [
			$this->getLine($eProductKg, 1.2, 3.0)
		]);

		$eSale = $this->prepareCompositionCreate($eProductFamily);
		$this->assertEquals([$idSimple], $eSale['cSaleOther']->getIds());

		$this->restart($eSale, 'sale', $idSimple);

		$this->assertEquals('sale', $eSale['compositionFrom']);
		$this->assertEquals($idSimple, $eSale['eSaleFrom']['id']);
		$this->assertEquals(0.6, $eSale['cProduct'][$eProductKg['id']]['item']['number'], 'la quantité du panier simple, sans prorata');
		$this->assertEquals(0.02, $eSale['cProduct'][$eProductTiny['id']]['item']['number']);
		$this->assertEquals(3.0, $eSale['cProduct'][$eProductPiece['id']]['item']['number']);

		$eSaleSimple = $this->prepareCompositionCreate($eProductSimple);
		$this->assertEquals([$idFamily], $eSaleSimple['cSaleOther']->getIds(), 'le panier simple repart aussi du familial');

	}

	/**
	 * Une composition posée repart aussi d'une autre, comme à la création : sans elle-même dans le menu, et avec les
	 * quantités reprises telles quelles (retour du 2026-12-06).
	 */
	public function testRestartUpdate(): void {

		$this->setClock(self::DAY.' 10:00:00');

		$eProductBasket = $this->createComposition('zz Posé', 15.0);
		$eProductKg = $this->createProduct('Carotte posée', ['privatePrice' => 3.0]);
		$eProductLeek = $this->createProduct('Poireau posé', ['privatePrice' => 4.0]);

		$idBefore = $this->postComposition($eProductBasket, $this->getDay(-7), [$this->getLine($eProductKg, 0.8, 3.0)]);
		$idPosed = $this->postComposition($eProductBasket, $this->getDay(0), [$this->getLine($eProductLeek, 2.0, 4.0)]);

		$eSale = $this->prepareCompositionUpdate(new Sale(['id' => $idPosed]));

		$this->assertEquals([$idBefore], $eSale['cSaleThisYear']->getIds(), 'la composition modifiée ne se propose pas');
		$this->assertTrue($eSale['cProduct'][$eProductLeek['id']]['checked'] ?? FALSE, 'sans départ, le contenu enregistré');

		$eSale = SaleLib::getById($idPosed);
		$eSale['compositionOf'] = \product\ProductLib::getCompositionById($eSale['compositionOf']);
		$eSale['cProduct'] = SaleLib::getForSale($eSale, excludeComposition: TRUE);
		ItemLib::generateItemsByCustomer($eSale['cProduct'], $eSale['customer'], $eSale);

		CompositionLib::fillForUpdate($eSale, 'sale', $idBefore);

		$this->assertEquals('sale', $eSale['compositionFrom']);
		$this->assertEquals(0.8, $eSale['cProduct'][$eProductKg['id']]['item']['number']);
		$this->assertFalse($eSale['cProduct'][$eProductLeek['id']]['checked'] ?? FALSE, 'le contenu enregistré laisse place au départ');
		$this->assertEquals($this->getDay(0), $eSale['deliveredAt'], 'la date reste celle de la composition');

		$eSale = SaleLib::getById($idPosed);
		$eSale['compositionOf'] = \product\ProductLib::getCompositionById($eSale['compositionOf']);
		$eSale['cProduct'] = SaleLib::getForSale($eSale, excludeComposition: TRUE);
		ItemLib::generateItemsByCustomer($eSale['cProduct'], $eSale['customer'], $eSale);

		CompositionLib::fillForUpdate($eSale, 'sale', $idBefore, $this->getDay(7));

		$this->assertEquals($this->getDay(7), $eSale['deliveredAt'], 'la date changée dans le champ suit la reprise');
		$this->assertFalse($eSale['cSaleThisYear']->offsetExists($idPosed), 'à une autre date, la composition modifiée ne se propose toujours pas');

	}

	/** Les autres paniers se rangent par nom dans l'ordre français, sans casse ni accents (retour du 2026-12-06). */
	public function testRestartOtherOrder(): void {

		$this->setClock(self::DAY.' 10:00:00');

		$eProductOpen = $this->createComposition('zz Ouvert', 15.0);
		$eProductKg = $this->createProduct('Carotte du tri', ['privatePrice' => 3.0]);

		$ids = [];

		foreach(['zz fanes', 'zz Écrin', 'zz abricot'] as $name) {
			$ids[$name] = $this->postComposition($this->createComposition($name, 10.0), $this->getDay(-3), [
				$this->getLine($eProductKg, 1.0, 3.0)
			]);
		}

		$eSale = $this->prepareCompositionCreate($eProductOpen);

		$this->assertEquals([$ids['zz abricot'], $ids['zz Écrin'], $ids['zz fanes']], $eSale['cSaleOther']->getIds());

	}

	/**
	 * Les unités reprises, rapportées au colis du jour ; deux lignes d'un produit s'additionnent, une
	 * ligne à zéro ne revient pas.
	 */
	public function testRestartPackaging(): void {

		$this->setClock(self::DAY.' 10:00:00');

		$eProductComposition = $this->createProduct('Panier pro repris', [
			'profile' => \product\Product::COMPOSITION,
			'compositionVisibility' => \product\Product::PRIVATE,
			'plant' => NULL,
			'unit' => NULL,
			'private' => FALSE,
			'privatePrice' => NULL,
			'pro' => TRUE,
			'proPrice' => 30.0,
		]);

		$eProductPackaging = $this->createProduct('Courge au colis', ['private' => FALSE, 'privatePrice' => NULL, 'pro' => TRUE, 'proPrice' => 2.0, 'proPackaging' => 5.0]);
		$eProductTwice = $this->createProduct('Navet sur deux lignes', ['private' => FALSE, 'privatePrice' => NULL, 'pro' => TRUE, 'proPrice' => 1.0]);
		$eProductZero = $this->createProduct('Radis à zéro', ['private' => FALSE, 'privatePrice' => NULL, 'pro' => TRUE, 'proPrice' => 1.0]);

		$id = $this->postComposition($eProductComposition, $this->getDay(-7), [
			$this->getLine($eProductPackaging, 3.0, 2.0, 2.0),
			$this->getLine($eProductTwice, 1.0, 1.0),
			$this->getLine($eProductTwice, 0.5, 1.0),
			$this->getLine($eProductZero, 0.0, 1.0)
		]);

		$eSale = $this->prepareCompositionCreate($eProductComposition);
		$this->restart($eSale, 'sale', $id);

		$this->assertEquals(5.0, $eSale['cProduct'][$eProductPackaging['id']]['item']['packaging']);
		$this->assertEquals(1.2, $eSale['cProduct'][$eProductPackaging['id']]['item']['number'], '3 colis de 2 font 6 unités, soit 1,2 colis de 5');
		$this->assertEquals(1.5, $eSale['cProduct'][$eProductTwice['id']]['item']['number']);
		$this->assertFalse($eSale['cProduct'][$eProductZero['id']]['checked'] ?? FALSE, 'une ligne à zéro ne revient pas');

	}

	/** « Repartir de » garde la date du panneau, celle d'une semaine de Paniers de l'année par exemple. */
	public function testRestartKeepsDate(): void {

		$this->setClock(self::DAY.' 10:00:00');

		$eProductComposition = $this->createComposition('Panier daté', 15.0);
		$eProduct = $this->createProduct('Chou daté', ['privatePrice' => 2.0]);

		$id = $this->postComposition($eProductComposition, $this->getDay(-7), [$this->getLine($eProduct, 1.0, 2.0)]);

		$eSale = $this->prepareCompositionCreate($eProductComposition);
		$this->restart($eSale, 'sale', $id, $this->getDay(5));

		$this->assertEquals($this->getDay(5), $eSale['deliveredAt']);
		$this->assertEquals('sale', $eSale['compositionFrom'], 'douze jours avant la date du panneau');

		$this->restart($eSale, 'sale', $id, $this->getDay(21));

		$this->assertEquals($this->getDay(21), $eSale['deliveredAt']);
		$this->assertEquals('empty', $eSale['compositionFrom'], 'vingt-huit jours avant la date du panneau, elle n\'est plus proposée');

	}

	/** Une composition demandée qui n'existe pas laisse le bon vide, comme une première composition. */
	public function testRestartMissing(): void {

		$this->setClock(self::DAY.' 10:00:00');

		$eProductComposition = $this->createComposition('Panier neuf', 15.0);
		$eProduct = $this->createProduct('Mâche du panier neuf', ['privatePrice' => 2.0]);

		$eSale = $this->prepareCompositionCreate($eProductComposition);

		$this->assertEquals('empty', $eSale['compositionFrom'], 'première composition : rien d\'où repartir');
		$this->assertTrue($eSale['cSaleThisYear']->empty());
		$this->assertEquals(0.0, $eSale['compositionGauge']['value']);
		$this->assertFalse($eSale['cProduct'][$eProduct['id']]['checked'] ?? FALSE);

		$id = $this->postComposition($eProductComposition, $this->getDay(-7), [$this->getLine($eProduct, 1.0, 2.0)]);

		$eSale = $this->prepareCompositionCreate($eProductComposition);
		$this->restart($eSale, 'sale', $id + 1000000);

		$this->assertEquals('empty', $eSale['compositionFrom'], 'une composition inconnue laisse le bon vide');
		$this->assertFalse($eSale['cProduct'][$eProduct['id']]['checked'] ?? FALSE);

		$eSale = $this->prepareCompositionCreate($eProductComposition);
		$this->restart($eSale, 'empty');

		$this->assertEquals('empty', $eSale['compositionFrom']);
		$this->assertFalse($eSale['cProduct'][$eProduct['id']]['checked'] ?? FALSE, 'une composition vide part vide, même avec une composition proche');

	}

	/** La prochaine livraison : la première vente confirmée du panier, après la dernière composition posée. */
	public function testNextDeliveredAt(): void {

		$this->setClock(self::DAY.' 10:00:00');

		$eProductComposition = $this->createComposition('Panier livré', 15.0);
		$eProduct = $this->createProduct('Carotte du panier livré', ['privatePrice' => 2.0]);

		$this->assertEquals(self::DAY, CompositionLib::getNextDeliveredAt($eProductComposition), 'sans vente ni composition : aujourd\'hui');

		foreach([2, 9] as $days) {
			$eSaleCustomer = $this->createSale(properties: ['preparationStatus' => Sale::CONFIRMED, 'deliveredAt' => $this->getDay($days)]);
			$this->inStructure($this->eStructure, fn() => $this->createItem($eSaleCustomer, $eProductComposition, 1.0, 15.0));
		}

		$this->assertEquals($this->getDay(2), CompositionLib::getNextDeliveredAt($eProductComposition));

		$this->postComposition($eProductComposition, $this->getDay(2), [$this->getLine($eProduct, 1.0, 2.0)]);

		$this->assertEquals($this->getDay(9), CompositionLib::getNextDeliveredAt($eProductComposition), 'la livraison déjà composée passe son tour');

	}

	/** Le poids d'une unité de chaque produit, exact, estimé ou inconnu. */
	public function testKilosByProducts(): void {

		$product = fn(int $id, ?string $unit, ?string $plant) => new \product\Product([
			'id' => $id,
			'unit' => ($unit === NULL) ? new \product\Unit() : new \product\Unit(['fqn' => $unit]),
			'plant' => ($plant === NULL) ? new \plant\Plant() : new \plant\Plant(['id' => $id, 'fqn' => $plant])
		]);

		$cProduct = new \Collection([
			1 => $product(1, 'kg', NULL),
			2 => $product(2, 'gram-500', 'carotte'),
			3 => $product(3, 'bunch', 'carotte'),
			4 => $product(4, 'one', 'chou-pe-tsai'),
			5 => $product(5, 'bunch', 'tomate'),
			6 => $product(6, 'tray', 'fraise'),
			7 => $product(7, NULL, NULL),
		]);

		$this->assertEquals([
			1 => ['kilos' => 1.0, 'estimated' => FALSE],
			2 => ['kilos' => 0.5, 'estimated' => FALSE],
			3 => ['kilos' => \toolbox\ToolboxSetting::COMPOSITION_WEIGHTS['carotte']['bunch'], 'estimated' => TRUE],
			4 => ['kilos' => \toolbox\ToolboxSetting::COMPOSITION_WEIGHTS['chou-pe-tsai']['one'], 'estimated' => TRUE],
			5 => ['kilos' => NULL, 'estimated' => TRUE],
			6 => ['kilos' => NULL, 'estimated' => TRUE],
			7 => ['kilos' => NULL, 'estimated' => TRUE],
		], CompositionLib::getKilosByProducts($cProduct));

	}

	/** Le bon d'une composition neuve, rempli d'après `$from` à la date `$deliveredAt` (celle du bon sinon), comme `sale.p.php` le prépare. */
	private function restart(Sale $eSale, string $from, int $sale = 0, ?string $deliveredAt = NULL): void {

		foreach($eSale['cProduct'] as $eProduct) {
			$eProduct['checked'] = FALSE;
		}

		\selling\ItemLib::generateItemsByCustomer($eSale['cProduct'], $eSale['customer'], $eSale);
		CompositionLib::fillWithRestart($eSale, $from, $deliveredAt ?? $eSale['deliveredAt'], $sale);

	}

	private function getDay(int $days): string {
		return date('Y-m-d', strtotime(self::DAY.' '.(($days < 0) ? '- '.abs($days) : '+ '.$days).' days'));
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

	private function getLine(\product\Product $eProductItem, float $number, float $unitPrice, ?float $packaging = NULL): array {

		return [
			'product' => $eProductItem['id'],
			'nature' => Item::GOOD,
			'organic' => Item::NO,
			'qualities' => [],
			'name' => NULL,
			'packaging' => $packaging,
			'locked' => Item::PRICE,
			'unit' => NULL,
			'unitPrice' => $unitPrice,
			'unitPriceInitial' => NULL,
			'number' => $number,
			'price' => NULL,
			'vatRate' => 5.5
		];

	}

}
?>
