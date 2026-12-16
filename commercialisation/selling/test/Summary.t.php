<?php
namespace selling;

/**
 * Photographie du comportement actuel du résumé des articles par produit sur
 * plusieurs ventes (selling/page/item.p.php summary) et des statistiques d'un
 * produit (AnalyzeLib, product/page/product.p.php analyze), ainsi que du rapport
 * de culture par espèce (ProductLib::getByPlant(), fillForReport()).
 *
 * Chaque agrégat était recalculé en SQL par le test avec les mêmes filtres que le Lib, sur les
 * ventes réelles de la structure : les deux côtés de l'égalité venaient de la même requête, et
 * l'attendu suivait donc toute dérive du Lib qu'il devait justement attraper. Le fichier pose
 * désormais ses produits et ses ventes sur une année révolue que la structure n'a jamais servie,
 * et attend des montants écrits en toutes lettres.
 *
 * Les ventes sont enregistrées hors taxes pour que le montant net hors taxes d'une ligne soit
 * exactement sa quantité fois son prix : une vente TTC ferait dépendre chaque attendu du taux de
 * TVA du pays de la structure.
 *
 * Écrit sur l'existant avant le chantier variantes-de-produits, à rejouer avant
 * chaque lot.
 *
 * Lancement : dev/test package=selling file=Summary
 */
class SummaryTest extends \catalog\CatalogFixtureTest {

	/**
	 * L'année sur laquelle le fichier travaille : antérieure à l'existence du produit, donc aucune
	 * vente ne peut l'atteindre autrement que par ici, et révolue, donc aucune horloge ne la périme.
	 */
	private const YEAR = 2012;

	private const DELIVERED_DAY = self::YEAR.'-08-25';

	protected function getTransactionModel(): \ModuleModel {
		return new ItemModel();
	}

	/** Les mêmes filtres que AnalyzeLib::filterItemStats() + filterItemComposition(), posés sur un modèle neuf. */
	private function filterStats(ItemModel $mItem): ItemModel {

		AnalyzeLib::filterItemStats($this->eStructure, mItem: $mItem);
		AnalyzeLib::filterItemComposition($this->eStructure, $mItem);

		return $mItem;

	}

	/**
	 * L'année de travail est-elle bien vide pour cette structure ?
	 *
	 * Ce n'est pas une lecture de l'existant dont le test dépendrait, c'est l'inverse : la preuve
	 * que ce qu'il comptera ensuite vient de lui seul.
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

	/**
	 * Une vente livrée hors taxes de l'année morte, avec ses articles.
	 *
	 * Le client par défaut est celui qui ne porte aucune remise : celui du décor en a une de 25 %,
	 * qui déplacerait chaque montant attendu.
	 */
	private function createSaleDelivered(array $items, string $deliveredAt = self::DELIVERED_DAY, Customer $eCustomer = new Customer()): Sale {

		if($eCustomer->empty()) {
			$eCustomer = $this->getCustomerOther();
		}

		$eSale = $this->createSale($eCustomer, [
			'deliveredAt' => $deliveredAt,
			'taxes' => Sale::EXCLUDING,
		]);

		foreach($items as [$eProduct, $number, $unitPrice]) {
			$this->createItem($eSale, $eProduct, number: $number, unitPrice: $unitPrice);
		}

		return SaleLib::getById($eSale['id']);

	}

	/** Résumé par produit : un bloc par produit, les quantités de chaque vente du jour. */
	public function testProductsBySales(): void {

		if($this->assertYearIsEmpty() === FALSE) {
			return;
		}

		$eProductCourgette = $this->getProduct();
		$eProductAubergine = $this->getProductOther();

		// Le second article de la première vente est libre (sans produit) : il ne doit pas former de bloc
		$eSaleFirst = $this->createSaleDelivered([
			[$eProductCourgette, 2.0, 2.7],
			[$eProductAubergine, 1.0, 4.0],
			[new \product\Product(), 1.0, 12.0],
		]);
		$eSaleSecond = $this->createSaleDelivered([[$eProductCourgette, 5.0, 2.7]]);

		$cSale = SaleLib::getByDeliveredDay($this->eStructure, self::DELIVERED_DAY);
		$this->assertEquals(2, $cSale->count(), 'les deux ventes du jour posé');

		$ccItem = ItemLib::getProductsBySales($this->eStructure, $cSale);

		$this->assertEquals([$eProductAubergine['id'], $eProductCourgette['id']], array_keys($ccItem->getArrayCopy()), 'un bloc par produit vendu, l\'article libre excepté');
		$this->assertEquals(1, $ccItem[$eProductAubergine['id']]->count());
		$this->assertEquals(2, $ccItem[$eProductCourgette['id']]->count(), 'la courgette des deux ventes');

		$names = [];

		foreach($ccItem as $product => $cItem) {

			foreach($cItem as $eItem) {
				$this->assertEquals($product, $eItem['product']['id'], 'chaque ligne du bloc porte le produit du bloc');
				$this->assertTrue($cSale->offsetExists($eItem['sale']['id']));
			}

			// Le libellé du résumé porte la famille depuis L2, et le tri le suit : sans quoi
			// « Courge Butternut - Grosse » se rangerait à la lettre G
			$names[] = $cItem->first()['product']->getName(withPrincipal: TRUE);

		}

		$sorted = $names;
		\L::getCollator()->sort($sorted);
		$this->assertEquals($sorted, $names, 'blocs triés par nom de produit');

		$this->assertEquals(
			[$eSaleFirst['id'], $eSaleSecond['id']],
			$ccItem[$eProductCourgette['id']]->getColumnCollection('sale')->getIds(),
			'les deux ventes du bloc courgette'
		);

		// Les articles sans produit ne figurent pas dans le résumé par produit
		$this->assertFalse($ccItem->offsetExists(''));
		$this->assertFalse($ccItem->offsetExists(0));

	}

	/**
	 * Un marché encore ouvert en caisse compte dans le chiffre du jour (`SaleLib::getNextByStructure()`), dont la tuile ouvre
	 * cette synthèse : il y figure donc avec ses produits, à côté du marché déjà clôturé. Un marché en brouillon ou
	 * annulé reste dehors, comme du chiffre.
	 */
	public function testOpenMarketInTheDay(): void {

		if($this->assertYearIsEmpty() === FALSE) {
			return;
		}

		$sales = [];

		foreach([Sale::SELLING, Sale::DELIVERED, Sale::DRAFT, Sale::CANCELED] as $preparationStatus) {
			$sales[$preparationStatus] = $this->createMarket(['deliveredAt' => self::DELIVERED_DAY, 'preparationStatus' => $preparationStatus]);
		}

		$this->createItem($sales[Sale::SELLING], $this->getProduct());

		$cSale = SaleLib::getByDeliveredDay($this->eStructure, self::DELIVERED_DAY);

		$this->assertEquals([$sales[Sale::SELLING]['id'], $sales[Sale::DELIVERED]['id']], $cSale->getIds(), 'le marché ouvert et le marché clôturé du jour, sans le brouillon ni l\'annulé');

		$ccItem = ItemLib::getProductsBySales($this->eStructure, $cSale);

		$this->assertTrue($ccItem->offsetExists($this->getProduct()['id']), 'le produit du marché ouvert a son bloc');

	}

	/** Résumé par vente : un bloc par vente, trié par client, articles par nom de produit. */
	public function testBySalesForSummary(): void {

		if($this->assertYearIsEmpty() === FALSE) {
			return;
		}

		$eSalePrivate = $this->createSaleDelivered([
			[$this->getProduct(), 2.0, 2.7],
			[$this->getProductOther(), 1.0, 4.0],
		]);
		$eSalePro = $this->createSaleDelivered([[$this->getProduct(), 5.0, 1.9]], eCustomer: $this->getCustomerPro());

		$cSale = SaleLib::getByDeliveredDay($this->eStructure, self::DELIVERED_DAY);
		$ccItem = ItemLib::getBySalesForSummary($this->eStructure, $cSale);

		$this->assertEquals(2, $ccItem->count(), 'un bloc par vente');

		foreach($ccItem as $sale => $cItem) {

			$this->assertTrue($cSale->offsetExists($sale));

			$names = [];
			foreach($cItem as $eItem) {
				$this->assertEquals($sale, $eItem['sale']['id']);
				$names[] = $eItem['product']->empty() ? '' : $eItem['product']['name'];
			}

			$sorted = $names;
			sort($sorted);
			$this->assertEquals($sorted, $names, 'articles de la vente '.$sale.' triés par nom de produit');

		}

		$this->assertEquals(
			[$this->getProductOther()['name'], $this->getProduct()['name']],
			$ccItem[$eSalePrivate['id']]->getColumnCollection('product')->getColumn('name'),
			'l\'aubergine avant la courgette dans le bloc de la vente'
		);

		// Filtre par type de client
		$cSalePrivate = SaleLib::getByDeliveredDay($this->eStructure, self::DELIVERED_DAY, Customer::PRIVATE);
		$this->assertEquals([$eSalePrivate['id']], $cSalePrivate->getIds(), 'la vente au particulier, pas celle au professionnel');
		$this->assertEquals(0, $cSalePrivate->find(fn($eSale) => $eSale['type'] !== Customer::PRIVATE)->count());

		$cSalePro = SaleLib::getByDeliveredDay($this->eStructure, self::DELIVERED_DAY, Customer::PRO);
		$this->assertEquals([$eSalePro['id']], $cSalePro->getIds());

	}

	/** Statistiques d'un produit : chiffre d'affaires de l'année, par mois, par unité, par client. */
	public function testProductAnalyze(): void {

		if($this->assertYearIsEmpty() === FALSE) {
			return;
		}

		$eProduct = $this->getProduct();

		// 2 × 2,70 + 5 × 2,70 en juin, 4 × 2,70 en août : 29,70 € nets hors taxes sur l'année
		$this->createSaleDelivered([[$eProduct, 2.0, 2.7], [$eProduct, 5.0, 2.7]], deliveredAt: self::YEAR.'-06-11');
		$this->createSaleDelivered([[$eProduct, 4.0, 2.7]]);

		// Une vente d'un autre produit, que les totaux du produit ne doivent jamais ramasser
		$this->createSaleDelivered([[$this->getProductOther(), 3.0, 4.0]]);

		$expected = 29.7;
		$search = new \Search(['type' => NULL, 'transaction' => NULL]);

		$this->assertEquals($expected, $this->filterStats(new ItemModel())
			->select(['turnover' => AnalyzeLib::getNetTurnoverField()])
			->whereProduct($eProduct)
			->where(new \Sql('EXTRACT(YEAR FROM deliveredAt)'), self::YEAR)
			->get()['turnover'], 'les articles posés totalisent bien le montant attendu');

		$cItemYear = AnalyzeLib::getProductYear($this->eStructure, $eProduct, self::YEAR, $search);
		$eItemYear = $cItemYear->find(fn($eItem) => $eItem['year'] === self::YEAR, limit: 1);
		$this->assertEquals($expected, $eItemYear['turnover']);
		$this->assertTrue($eItemYear['turnoverGlobal'] >= $eItemYear['turnover'], 'le global de la structure englobe le produit');

		$cItemMonth = AnalyzeLib::getProductMonths($eProduct, self::YEAR, clone $search);
		$this->assertEquals([8, 6], $cItemMonth->getColumn('month'), 'les deux mois servis, et eux seuls, du plus récent au plus ancien');
		$this->assertEquals([10.8, 18.9], $cItemMonth->getColumn('turnover'));
		$this->assertEquals($expected, round(array_sum($cItemMonth->getColumn('turnover')), 2), 'la somme des mois vaut l\'année');
		// COUNT(DISTINCT product) sans cast : la valeur arrive en chaîne
		$this->assertEquals('1', max($cItemMonth->getColumn('products')), 'un seul produit compté');

		$cItemUnit = AnalyzeLib::getProductUnits($eProduct, self::YEAR, clone $search);
		$this->assertEquals(1, $cItemUnit->count(), 'le produit ne se vend qu\'au kilo');
		$this->assertEquals($expected, round(array_sum($cItemUnit->getColumn('turnover')), 2), 'la somme des unités vaut l\'année');

		// Chaque semaine et chaque client est arrondi au centime avant la somme : l'écart avec l'année reste sous 5 centimes
		$cItemWeek = AnalyzeLib::getProductWeeks($eProduct, self::YEAR, clone $search);
		$this->assertTrue(abs($expected - array_sum($cItemWeek->getColumn('turnover'))) < 0.05, 'la somme des semaines vaut l\'année à l\'arrondi près');

		$ccItemCustomer = AnalyzeLib::getProductCustomers($eProduct, self::YEAR, clone $search);
		$this->assertTrue($ccItemCustomer->offsetExists(self::YEAR));
		$this->assertTrue(abs($expected - array_sum($ccItemCustomer[self::YEAR]->getColumn('turnover'))) < 0.05, 'la somme des clients vaut l\'année à l\'arrondi près');

		// Par type de client : l'année demandée et la précédente, indexées par année puis type
		$ccItemType = AnalyzeLib::getProductTypes($eProduct, self::YEAR, clone $search);
		$this->assertTrue($ccItemType->offsetExists(self::YEAR));
		$this->assertTrue(abs($expected - array_sum($ccItemType[self::YEAR]->getColumn('turnover'))) < 0.05, 'la somme des types vaut l\'année à l\'arrondi près');

		// Par produit et unité, pour la liste
		$cItemTurnover = AnalyzeLib::getProductsTurnover($this->eStructure, new \Collection([$eProduct]), self::YEAR, clone $search);
		$this->assertEquals($expected, round(array_sum($cItemTurnover->getColumn('turnover')), 2));
		$this->assertTrue($cItemTurnover->offsetExists($eProduct['id'].'-'.$eProduct['unit']['id']));

	}

	/** Rapport de culture : les produits d'une espèce et leur chiffre d'affaires sur la période. */
	public function testProductsOfPlantForReport(): void {

		if($this->assertYearIsEmpty() === FALSE) {
			return;
		}

		$eProductSold = $this->getProduct();

		// Un second produit de la même espèce, jamais vendu : le rapport le montre à zéro
		$eProductUnsold = $this->getProductOther();

		$this->createSaleDelivered([[$eProductSold, 2.0, 2.7], [$eProductSold, 5.0, 2.7]]);

		$ePlant = $this->getPlant();
		$cProduct = \product\ProductLib::getByPlant($ePlant);

		$this->assertEquals(0, $cProduct->find(fn($eProduct) => $eProduct['plant']->is($ePlant) === FALSE)->count(), 'tous les produits rendus sont de l\'espèce demandée');

		// `getByPlant()` rend une liste ordonnée par nom, sans index : les deux produits s'y
		// retrouvent par leur identifiant, et `clone: FALSE` garde les éléments que remplira le rapport
		$eProduct = $cProduct->find(fn($eProduct) => $eProduct->is($eProductSold), limit: 1, clone: FALSE);
		$eProductZero = $cProduct->find(fn($eProduct) => $eProduct->is($eProductUnsold), limit: 1, clone: FALSE);

		$this->assertTrue($eProduct->notEmpty(), 'le produit vendu est dans le rapport de l\'espèce');
		$this->assertTrue($eProductZero->notEmpty(), 'le produit jamais vendu aussi');

		AnalyzeLib::fillForReport($this->eStructure, $cProduct, self::YEAR.'-01-01', self::YEAR.'-12-31');

		$this->assertEquals(18.9, $eProduct['sales']['turnover'], '2 kg puis 5 kg à 2,70 €');
		$this->assertEquals(7.0, $eProduct['sales']['quantity']);
		$this->assertTrue($eProductZero['sales']->empty(), 'un produit de l\'espèce jamais vendu ne reçoit aucun total');

		// Sans période : zéro partout
		AnalyzeLib::fillForReport($this->eStructure, $cProduct, NULL, NULL);
		$this->assertEquals(0.0, $eProduct['sales']['turnover']);

	}

	/** Onglets ventes et achats de la fiche produit (ItemLib::getSalesByProduct(), getPurchasesByProduct()). */
	public function testSalesAndPurchasesByProduct(): void {

		if($this->assertYearIsEmpty() === FALSE) {
			return;
		}

		$eProduct = $this->getProduct();

		// L'onglet ne montre que les 50 dernières lignes (Item.l.php:357) : une ligne de plus pour l'éprouver
		$items = [];

		for($position = 0; $position < 51; $position++) {
			$items[] = [$eProduct, 1.0, 2.7];
		}

		$this->createSaleDelivered($items);

		$eSalePurchase = $this->createPurchase([[$eProduct, 3.0, 1.2]]);

		$cItemSale = ItemLib::getSalesByProduct($eProduct);
		$cItemPurchase = ItemLib::getPurchasesByProduct($eProduct);

		$this->assertEquals(50, $cItemSale->count(), 'la page de l\'onglet s\'arrête à cinquante lignes');
		$this->assertEquals(1, $cItemPurchase->count());
		$this->assertEquals($eSalePurchase['id'], $cItemPurchase->first()['sale']['id']);

		foreach($cItemSale as $eItem) {
			$this->assertTrue($eItem['sale']->notEmpty());
			$this->assertTrue(in_array($eItem['sale']['profile'], [Sale::SALE, Sale::SALE_MARKET]), 'un article de marché vu depuis la vente encaissée, jamais depuis le marché parent');
			$this->assertTrue($eItem['quantity'] > 0);
			$this->assertTrue($eItem['unit']->notEmpty());
		}

	}

	/** Un achat de la structure : même table que la vente, le profil seul les distingue. */
	private function createPurchase(array $items): Sale {

		$eSale = $this->createSale($this->getCustomerOther(), [
			'profile' => Sale::PURCHASE,
			'deliveredAt' => self::DELIVERED_DAY,
			'taxes' => Sale::EXCLUDING,
		]);

		foreach($items as [$eProduct, $number, $unitPrice]) {
			$this->createItem($eSale, $eProduct, number: $number, unitPrice: $unitPrice);
		}

		return SaleLib::getById($eSale['id']);

	}

}
?>
