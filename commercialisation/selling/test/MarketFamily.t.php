<?php
namespace selling;

/**
 * L2 arbitrage D : ItemLib::applyMarketFamilyGrouping() ne trie jamais $cItemMarket — une tuile
 * déjà repérée par le producteur ne doit pas se déplacer, contrairement au récapitulatif PDF
 * (arbitrage C, ItemLib::applyFamilyGrouping()) qui peut se permettre de trier puisqu'il se lit
 * une fois. Elle pose familyId/familyName/familyCount/familyMembers pour que Market.u.php sache,
 * sans requête ni calcul, replier une famille sous une seule tuile (Market.u.php::getFamilyTile()).
 *
 * Une famille dont une seule variante est présente dans le résultat reste ordinaire, même règle
 * qu'en C (SummaryFamily.t.php).
 *
 * Isolation : aucune écriture en base, les éléments sont construits à la main — pas de
 * transaction à annuler, getTransactionModel() posé par convention avec le reste du package.
 *
 * Lancement : dev/test package=selling file=MarketFamily
 */
class MarketFamilyTest extends \dev\ApiTest {

	protected function getTransactionModel(): \ModuleModel {
		return new ItemModel();
	}

	private function getProduct(int $id, string $name, \product\Product $eVariantOf = new \product\Product(), ?string $vignette = NULL): \product\Product {
		return new \product\Product(['id' => $id, 'name' => $name, 'variantOf' => $eVariantOf, 'vignette' => $vignette, 'profile' => \product\Product::PLANT]);
	}

	private function getMarketItem(int $id, string $name, \product\Product $eProduct): Item {
		return new Item(['id' => $id, 'name' => $name, 'product' => $eProduct, 'unit' => new \product\Unit(), 'unitPrice' => 3.0, 'unitPriceInitial' => NULL, 'locked' => Item::PRICE, 'number' => NULL, 'price' => NULL, 'packaging' => NULL]);
	}

	public function testAppliesGroupingWithoutReordering(): void {

		$eProductPrincipal = $this->getProduct(90001, 'Famille Ai D');
		$eProductPrincipal['priceMode'] = \product\Product::VARIANT;

		$eProductVariantFirst = $this->getProduct(90002, 'Famille Ai D - Grosse', $eProductPrincipal);
		$eProductVariantSecond = $this->getProduct(90003, 'Famille Ai D - Petite', $eProductPrincipal);
		$eProductSimple = $this->getProduct(90004, 'Solo Ai D');

		$eProductSoloPrincipal = $this->getProduct(90005, 'Famille solo Ai D');
		$eProductSoloPrincipal['priceMode'] = \product\Product::VARIANT;
		$eProductVariantSolo = $this->getProduct(90006, 'Famille solo Ai D - Grosse', $eProductSoloPrincipal);

		// L'ordre est délibérément dispersé : Grosse (1) et Petite (4) de la même famille ne se
		// suivent pas, comme au marché réel où les noms de variantes ne partagent pas de préfixe.
		$cItemMarket = new \Collection([
			1 => $this->getMarketItem(1, 'Famille Ai D - Grosse', $eProductVariantFirst),
			2 => $this->getMarketItem(2, 'Solo Ai D', $eProductSimple),
			3 => $this->getMarketItem(3, 'Famille solo Ai D - Grosse', $eProductVariantSolo),
			4 => $this->getMarketItem(4, 'Famille Ai D - Petite', $eProductVariantSecond),
		]);

		ItemLib::applyMarketFamilyGrouping($cItemMarket);

		$this->assertEquals([1, 2, 3, 4], $cItemMarket->getIds(), 'applyMarketFamilyGrouping() ne trie jamais la collection');

		$this->assertEquals(90001, $cItemMarket[1]['familyId']);
		$this->assertEquals('Famille Ai D', $cItemMarket[1]['familyName']);
		$this->assertEquals(2, $cItemMarket[1]['familyCount']);
		$this->assertEquals([1, 4], $cItemMarket[1]['familyMembers']->getIds(), 'les deux variantes de la famille, dans leur ordre d\'origine');

		$this->assertEquals(90001, $cItemMarket[4]['familyId']);
		$this->assertEquals(2, $cItemMarket[4]['familyCount']);

		$this->assertEquals(NULL, $cItemMarket[2]['familyId'], 'un produit sans variante ne porte pas de famille');
		$this->assertEquals(0, $cItemMarket[2]['familyCount']);
		$this->assertEquals(0, $cItemMarket[2]['familyMembers']->count());

		$this->assertEquals(90005, $cItemMarket[3]['familyId'], 'la famille existe toujours, une seule de ses variantes est au marché');
		$this->assertEquals(1, $cItemMarket[3]['familyCount'], 'une seule variante présente : pas de regroupement, même raisonnement qu\'en C');

	}

	public function testFamilyTileRendersOnceAndHidesMismatchedPrice(): void {

		$eProductPrincipal = $this->getProduct(90011, 'Famille Ai D2');
		$eProductPrincipal['priceMode'] = \product\Product::VARIANT;

		$eProductVariantFirst = $this->getProduct(90012, 'Famille Ai D2 - Grosse', $eProductPrincipal);
		$eProductVariantSecond = $this->getProduct(90013, 'Famille Ai D2 - Petite', $eProductPrincipal);

		$eProductSharedPrincipal = $this->getProduct(90014, 'Famille partagée Ai D2');
		$eProductSharedPrincipal['priceMode'] = \product\Product::SHARED;

		$eProductSharedFirst = $this->getProduct(90015, 'Famille partagée Ai D2 - Grosse', $eProductSharedPrincipal);
		$eProductSharedSecond = $this->getProduct(90016, 'Famille partagée Ai D2 - Petite', $eProductSharedPrincipal);

		$eItemVariantFirst = $this->getMarketItem(11, 'Famille Ai D2 - Grosse', $eProductVariantFirst);
		$eItemVariantSecond = $this->getMarketItem(12, 'Famille Ai D2 - Petite', $eProductVariantSecond);
		$eItemSharedFirst = $this->getMarketItem(13, 'Famille partagée Ai D2 - Grosse', $eProductSharedFirst);
		$eItemSharedSecond = $this->getMarketItem(14, 'Famille partagée Ai D2 - Petite', $eProductSharedSecond);

		$cItemMarket = new \Collection([
			11 => $eItemVariantFirst,
			12 => $eItemVariantSecond,
			13 => $eItemSharedFirst,
			14 => $eItemSharedSecond,
		]);

		ItemLib::applyMarketFamilyGrouping($cItemMarket);

		$eSale = new Sale(['id' => 999999, 'preparationStatus' => Sale::DRAFT, 'profile' => Sale::SALE_MARKET, 'type' => Customer::PRIVATE, 'structure' => $this->eStructure]);

		$h = $this->displaySaleItems($eSale, $cItemMarket);

		$this->assertEquals(2, substr_count($h, 'data-family="'), 'une tuile de famille par famille (deux familles ici)');
		$this->assertEquals(4, substr_count($h, 'data-family-child='), 'les 4 variantes (2+2) sont des tuiles de grille ordinaires, sans bandeau ni grid-column');
		$this->assertFalse(str_contains($this->getFamilyTile($h, 90011), \util\TextUi::money(3.0)), 'régime par variante : pas de prix sur la tuile de famille, il mentirait');
		$this->assertTrue(str_contains($this->getFamilyTile($h, 90014), \util\TextUi::money(3.0)), 'régime partagé : le prix commun est légitime, affiché');

		// Toutes les variantes commencent fermées (hidden), l'état ouvert vit en JS (SellingMarketFamily.open)
		$this->assertEquals(4, substr_count($h, ' hidden>'), 'les 4 tuiles de variante démarrent fermées côté serveur');

	}

	/** La tuile repliée d'une famille, de son nœud jusqu'à la première de ses variantes. */
	private function getFamilyTile(string $h, int $familyId): string {

		$start = strpos($h, 'data-family="'.$familyId.'"');

		return substr($h, $start, strpos($h, 'data-family-child="'.$familyId.'"', $start) - $start);

	}

	private function displaySaleItems(Sale $eSale, \Collection $cItemMarket, \Collection $cItemSale = new \Collection()): string {

		// displaySaleItems() est protected : appelée en temps normal par displaySale(), qui
		// exigerait ici de fabriquer un eSaleMarket et un cMethod complets pour un rendu qui ne
		// les lit même pas. La réflexion isole le rendu des tuiles de ce qui l'entoure.
		// Le barème et l'origine de la baisse sont posés sur chaque ligne par la page
		// (`GridLib::applyPriceStepsByCustomer()`), et la caisse les lit sans garde comme le reste de
		// ce que la page prépare. Les lignes de ce test sont fabriquées à la main : elles portent
		// donc ce que la page leur donnerait, comme la vente porte la configuration commerciale de sa structure.

		foreach([$cItemMarket, $cItemSale] as $cItem) {
			foreach($cItem as $eItem) {
				$eItem['priceSteps'] ??= [];
				$eItem['priceStepApplied'] ??= FALSE;
			}
		}

		$method = new \ReflectionMethod(MarketUi::class, 'displaySaleItems');

		return $method->invoke(new MarketUi(), $eSale, $cItemSale, $cItemMarket);

	}

	/**
	 * Piège vu en direct (Chrome, dev) le 05/09 : une tuile ordinaire (hors famille) passe par le
	 * même getSaleItem() que les variantes, et lire ['vignette'] sur le Product() vide du cas
	 * « pas de famille » levait « Undefined array key » — corrigé en ne touchant à variantOf que
	 * si isFamilyChild est vrai.
	 */
	public function testOrdinaryTileRendersWithoutTouchingFamilyLink(): void {

		$eProductSimple = $this->getProduct(90031, 'Solo Ai D4');

		$cItemMarket = new \Collection([
			31 => $this->getMarketItem(31, 'Solo Ai D4', $eProductSimple),
		]);

		ItemLib::applyMarketFamilyGrouping($cItemMarket);

		$eSale = new Sale(['id' => 999999, 'preparationStatus' => Sale::DRAFT, 'profile' => Sale::SALE_MARKET, 'type' => Customer::PRIVATE, 'structure' => $this->eStructure]);

		$h = $this->displaySaleItems($eSale, $cItemMarket);

		$this->assertTrue($h !== '', 'la tuile ordinaire se rend');
		$this->assertEquals(0, substr_count($h, 'data-family-child='));

	}

	/**
	 * Décidé le 06/09 : « une famille dont des variantes sont déjà dans la vente s'ouvre d'emblée ».
	 * `$cItemSale` porte une ligne déjà vendue pour une des deux variantes : la tuile de famille
	 * rend directement `market-item-family-open` + `data-family-open-by-default="1"`, et aucune
	 * de ses filles ne porte `hidden` — le serveur ne dépend pas de SellingMarketFamily pour
	 * montrer l'état initial correct (aucun flash à charge du JS).
	 */
	public function testFamilyOpensByDefaultWhenAMemberIsAlreadySold(): void {

		$eProductPrincipal = $this->getProduct(90041, 'Famille vendue Ai D6');
		$eProductPrincipal['priceMode'] = \product\Product::VARIANT;
		$eProductVariantFirst = $this->getProduct(90042, 'Famille vendue Ai D6 - A', $eProductPrincipal);
		$eProductVariantSecond = $this->getProduct(90043, 'Famille vendue Ai D6 - B', $eProductPrincipal);

		$cItemMarket = new \Collection([
			41 => $this->getMarketItem(41, 'Famille vendue Ai D6 - A', $eProductVariantFirst),
			42 => $this->getMarketItem(42, 'Famille vendue Ai D6 - B', $eProductVariantSecond),
		]);

		ItemLib::applyMarketFamilyGrouping($cItemMarket);

		// La ligne déjà vendue, indexée par produit comme le lit getSaleItemWithMerchant()
		$eItemSaleExisting = new Item(['id' => 4100, 'product' => $eProductVariantFirst, 'name' => 'Famille vendue Ai D6 - A', 'unit' => new \product\Unit(), 'unitPrice' => 3.0, 'unitPriceInitial' => NULL, 'locked' => Item::PRICE, 'number' => 2.0, 'price' => 6.0, 'packaging' => NULL]);
		$cItemSale = new \Collection([90042 => $eItemSaleExisting]);

		$eSale = new Sale(['id' => 999999, 'preparationStatus' => Sale::DRAFT, 'profile' => Sale::SALE_MARKET, 'type' => Customer::PRIVATE, 'structure' => $this->eStructure]);

		$h = $this->displaySaleItems($eSale, $cItemMarket, $cItemSale);

		$this->assertEquals(1, substr_count($h, 'market-item-family-open'), 'la tuile de famille est ouverte dès le rendu serveur');
		$this->assertEquals(1, substr_count($h, 'data-family-open-by-default="1"'), 'le signal qui permet à SellingMarketFamily de semer son état une fois');
		$this->assertEquals(0, substr_count($h, ' hidden>'), 'aucune des deux filles ne démarre fermée');

	}

	/** Contrôle négatif du même mécanisme : sans ligne déjà vendue, la famille reste fermée. */
	public function testFamilyStaysClosedByDefaultWithoutAnySoldMember(): void {

		$eProductPrincipal = $this->getProduct(90044, 'Famille non vendue Ai D6');
		$eProductPrincipal['priceMode'] = \product\Product::VARIANT;
		$eProductVariantFirst = $this->getProduct(90045, 'Famille non vendue Ai D6 - A', $eProductPrincipal);
		$eProductVariantSecond = $this->getProduct(90046, 'Famille non vendue Ai D6 - B', $eProductPrincipal);

		$cItemMarket = new \Collection([
			45 => $this->getMarketItem(45, 'Famille non vendue Ai D6 - A', $eProductVariantFirst),
			46 => $this->getMarketItem(46, 'Famille non vendue Ai D6 - B', $eProductVariantSecond),
		]);

		ItemLib::applyMarketFamilyGrouping($cItemMarket);

		$eSale = new Sale(['id' => 999999, 'preparationStatus' => Sale::DRAFT, 'profile' => Sale::SALE_MARKET, 'type' => Customer::PRIVATE, 'structure' => $this->eStructure]);

		$h = $this->displaySaleItems($eSale, $cItemMarket, new \Collection());

		$this->assertEquals(0, substr_count($h, 'market-item-family-open'));
		$this->assertEquals(0, substr_count($h, 'data-family-open-by-default'));
		$this->assertEquals(2, substr_count($h, ' hidden>'), 'les deux filles démarrent fermées');

	}

	/**
	 * Défaut du 07/09 (« -1 casse la caisse ») : item.p.php::doDelete construisait
	 * `cItemMarket` par `ItemLib::getBySale()` seul, sans `applyMarketFamilyGrouping()` — le seul
	 * des trois appelants de `displaySale()` à l'omettre. Ce test reproduit cet oubli directement
	 * (pas de grouping avant le rendu) plutôt que de passer par la route, pour rester rapide et
	 * ne dépendre d'aucune fixture de vente.
	 *
	 * `Test::assertError()` (framework/core/Test.php:318) est lui-même cassé (`new \Exception()`
	 * appelé avec 5 arguments, qui n'en accepte que 3 — jamais utilisé ailleurs dans le dépôt) :
	 * capture le warning à la main plutôt que de s'y fier.
	 */
	public function testFamilyTileRaisesWithoutGroupingBeforehand(): void {

		$eProductPrincipal = $this->getProduct(90050, 'Sans regroupement Ai D7');
		$eProductPrincipal['priceMode'] = \product\Product::VARIANT;
		$eProductVariant = $this->getProduct(90051, 'Sans regroupement Ai D7 - Grosse', $eProductPrincipal);

		$cItemMarket = new \Collection([51 => $this->getMarketItem(51, 'Sans regroupement Ai D7 - Grosse', $eProductVariant)]);

		$eSale = new Sale(['id' => 999999, 'preparationStatus' => Sale::DRAFT, 'profile' => Sale::SALE_MARKET, 'type' => Customer::PRIVATE, 'structure' => $this->eStructure]);

		$warning = NULL;

		set_error_handler(function(int $code, string $message) use (&$warning): bool {
			$warning = $message;
			return TRUE;
		}, E_WARNING);

		$this->displaySaleItems($eSale, $cItemMarket, new \Collection());

		restore_error_handler();

		$this->assertEquals('Undefined array key "familyCount"', $warning, 'sans regroupement préalable, le rendu doit lever ce warning — s\'il disparaît, une garde défensive a probablement remplacé le vrai correctif');

	}

}
