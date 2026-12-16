<?php
namespace shop;

/**
 * La synthèse d'une livraison de boutique (le tableau des produits vendus et le camembert « Part du
 * chiffre d'affaires », `DateUi::getPanelSummary()`) ne compte jamais un panier composé et ses
 * ingrédients en même temps.
 *
 * Remonté le 2026-09-20 par une structure : sur une livraison portant des paniers composés, le
 * graphe mêlait les paniers aux produits qui les composent, et la somme des parts valait donc près
 * du double de ce qui a été vendu. Mesuré le même jour sur une livraison réelle : 6 026,63 € de
 * lignes pour 5 458,80 € vendus.
 *
 * Le choix se fait par `Member::viewAnalyzeComposition`, la préférence que porte déjà le
 * commutateur « puzzle » des autres écrans d'analyse : `DateLib::applySummary()` la pose sur la
 * requête par `AnalyzeLib::filterItemComposition()`, et les deux vues rendent le même total.
 *
 * Isolation : une transaction par méthode, annulée en tearDown().
 *
 * Lancement : dev/test package=shop file=DateSummaryComposition
 */
class DateSummaryCompositionTest extends \catalog\CatalogFixtureTest {

	/** Le prix du panier, et la somme des deux articles qui le composent. */
	private const BASKET_PRICE = 20.0;

	protected function getTransactionModel(): \ModuleModel {
		return new \selling\SaleModel();
	}

	/**
	 * Sans filtre, le panier et ses ingrédients sont tous les deux dans la synthèse : c'est le
	 * défaut remonté. Le test le pose d'abord, sans quoi rien ne prouverait que les deux vues
	 * suivantes écartent quelque chose.
	 */
	public function testSummaryCarriesBothWithoutFilter(): void {

		[$eStructure, $eDate, $eProductBasket] = $this->createDeliveryWithComposition();

		$cItem = \selling\ItemLib::getSummaryByDate(new \structure\Structure(), $eDate);

		$this->assertEquals(3, $cItem->count(), 'le panier et ses deux ingrédients, sans filtre');
		$this->assertEquals(self::BASKET_PRICE * 2, round($cItem->sum('price'), 2), 'le chiffre d\'affaires compté deux fois');

	}

	/** Vue « panier » : les ingrédients sortent, le panier reste, le total est celui de la vente. */
	public function testSummaryKeepsTheBasket(): void {

		[$eStructure, $eDate, $eProductBasket] = $this->createDeliveryWithComposition();

		$cItem = $this->getSummary($eStructure, $eDate, \structure\Member::COMPOSITION);

		$this->assertEquals(1, $cItem->count(), 'le panier seul');
		$this->assertEquals($eProductBasket['id'], $cItem->first()['product']['id']);
		$this->assertEquals(self::BASKET_PRICE, round($cItem->sum('price'), 2));
		$this->assertTrue($cItem->first()['containsComposition'], 'la synthèse dit qu\'elle porte un produit composé, ce qui commande le commutateur');

	}

	/** Vue « composition » : le panier sort, ses ingrédients restent, et le total ne bouge pas. */
	public function testSummaryKeepsTheIngredients(): void {

		[$eStructure, $eDate, $eProductBasket] = $this->createDeliveryWithComposition();

		$cItem = $this->getSummary($eStructure, $eDate, \structure\Member::INGREDIENT);

		$this->assertEquals(2, $cItem->count(), 'les deux ingrédients');
		$this->assertEquals(self::BASKET_PRICE, round($cItem->sum('price'), 2), 'la ventilation rend exactement le prix du panier');
		$this->assertFalse($cItem->contains(fn($eItem) => $eItem['product']->is($eProductBasket)), 'le panier ne doit plus être compté');
		$this->assertTrue($cItem->first()['containsIngredient'], 'la synthèse dit qu\'elle porte une composition');

	}

	/** `applySummary()` pose le filtre : c'est par lui que le panneau reçoit sa collection. */
	public function testPanelSummaryIsFiltered(): void {

		[$eStructure, $eDate] = $this->createDeliveryWithComposition();

		$this->setView($eStructure, \structure\Member::COMPOSITION);

		DateLib::applySales($eDate);
		DateLib::applySummary($eDate, $eStructure, FALSE);

		$this->assertEquals(1, $eDate['cItemSummary']->count(), 'le panneau reçoit la vue « panier »');
		$this->assertEquals(self::BASKET_PRICE, round($eDate['cItemSummary']->sum('price'), 2));

	}

	/** La collection de synthèse sous la vue demandée, le modèle étant celui que `applySummary()` filtre. */
	private function getSummary(\structure\Structure $eStructure, Date $eDate, string $view): \Collection {

		$this->setView($eStructure, $view);

		\selling\AnalyzeLib::filterItemComposition($eStructure);

		return \selling\ItemLib::getSummaryByDate(new \structure\Structure(), $eDate);

	}

	private function setView(\structure\Structure $eStructure, string $view): void {

		$eMember = $eStructure->getMember();

		$this->assertTrue($eMember->notEmpty(), 'la préférence vit sur l\'adhésion : sans elle le commutateur ne s\'affiche pas');

		\structure\Member::model()
			->select(['viewAnalyzeComposition'])
			->update($eMember->merge(['viewAnalyzeComposition' => $view]));

	}

	/**
	 * Une livraison de boutique portant une vente confirmée d'un panier composé de deux produits,
	 * à 10 € chacun : la composition est posée par l'API, le geste réel, puis
	 * `ItemLib::createIngredients()` la recopie sur l'article vendu comme le fait une commande.
	 */
	private function createDeliveryWithComposition(): array {

		$eStructure = $this->eStructure;

		$eProductBasket = $this->createProduct('Panier de la synthèse', [
			'profile' => \product\Product::COMPOSITION,
			'plant' => NULL,
			'unit' => NULL,
			'compositionVisibility' => \product\Product::PRIVATE,
			'privatePrice' => self::BASKET_PRICE,
			'pro' => FALSE,
			'proPrice' => NULL,
		]);

		$this->postComposition($eProductBasket, [$this->getProduct(), $this->getProductOther()]);

		$eShop = $this->createShop('Boutique de la synthèse');

		$eDate = new Date([
			'shop' => $eShop,
			'type' => Date::PRIVATE,
			'structure' => $eStructure,
			'status' => Date::ACTIVE,
			'orderStartAt' => date('Y-m-d H:i:s', strtotime('-1 hour')),
			'orderEndAt' => date('Y-m-d H:i:s', strtotime('+2 day')),
			'deliveryDate' => date('Y-m-d', strtotime('+3 day')),
			'points' => [],
			'catalogs' => [],
			'source' => 'date-free'
		]);

		DateLib::create($eDate);

		$eSale = $this->createSale(properties: [
			'shop' => $eShop,
			'shopDate' => $eDate,
			'preparationStatus' => \selling\Sale::CONFIRMED,
			'deliveredAt' => $eDate['deliveryDate'],
		]);

		// ItemLib::create() pose seul les ingrédients d'un article composé
		$eItem = $this->createItem($eSale, $eProductBasket, 1.0, self::BASKET_PRICE)->first();

		$this->assertEquals(2, \selling\Item::model()->whereIngredientOf($eItem)->count(), 'le panier vendu porte ses deux ingrédients');

		return [$eStructure, DateLib::getById($eDate['id']), $eProductBasket];

	}

	/** La composition du jour de la vente, par l'API : deux produits à parts égales. */
	private function postComposition(\product\Product $eProductBasket, array $products): void {

		$response = $this->callApi('POST', 'composition', body: [
			'product' => $eProductBasket['id'],
			'deliveredAt' => \Clock::date(),
			'productsList' => array_map(fn($eProduct) => [
				'product' => $eProduct['id'],
				'nature' => \selling\Item::GOOD,
				'organic' => \selling\Item::NO,
				'qualities' => [],
				'name' => NULL,
				'packaging' => NULL,
				'locked' => \selling\Item::PRICE,
				'unit' => NULL,
				'unitPrice' => self::BASKET_PRICE / 2,
				'unitPriceInitial' => NULL,
				'number' => 1,
				'price' => NULL,
				'vatRate' => 5.5
			], $products)
		]);

		$this->assertEquals(201, $response['status'], json_encode($response['body']));

	}

}
