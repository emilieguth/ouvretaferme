<?php
namespace selling;

/**
 * Test bout-en-bout des API publiques des paniers : la composition
 * (commercialisation/selling/api/Composition_0_1beta.a.php) et ses ingrédients
 * (api/CompositionItem_0_1beta.a.php).
 *
 * Le fichier empruntait à la copie de production le panier sur lequel il travaille (le premier
 * produit COMPOSITION actif par identifiant), le produit qu'il y met (le premier venu, sans même un
 * tri), la composition qu'il relit et le client de sa dernière vente. La structure de référence n'en
 * porte que deux, de paniers : le jour où l'une est désactivée ou où la première par identifiant
 * change de tarification, la moitié du fichier tombe sans que rien n'ait bougé dans l'API. Il pose
 * désormais son panier, son produit et ses compositions sur le décor du catalogue
 * (`\catalog\CatalogFixtureTest`), dans la transaction de la méthode.
 *
 * Ce qu'il continue de lire sans le poser tient au contrat de l'API et non à une ligne précise : les
 * listes comparent leur réponse au total réel de la structure, ce qui est justement ce qu'elles
 * doivent vérifier. Le total ne peut pas être vide, puisque le cas a posé la sienne avant de compter.
 *
 * Lancement : dev/test package=selling file=CompositionApi
 */
class CompositionApiTest extends \catalog\CatalogFixtureTest {

	protected function getTransactionModel(): \ModuleModel {
		return new SaleModel();
	}

	/**
	 * Le panier du cas : destiné aux particuliers, donc les prix saisis dans ses compositions sont TTC.
	 *
	 * Un produit COMPOSITION ne se rattache à aucune espèce ni à aucune unité : ce n'est pas une
	 * denrée, c'est le contenant que les compositions remplissent.
	 */
	protected function getProductComposition(): \product\Product {

		return $this->once('productComposition', fn() => $this->createProduct('Panier du décor', [
			'profile' => \product\Product::COMPOSITION,
			'plant' => NULL,
			'unit' => NULL,
			'private' => TRUE,
			'privatePrice' => 12.0,
			'pro' => FALSE,
			'proPrice' => NULL,
		]));

	}

	/**
	 * Une date libre pour une nouvelle composition du panier : deux compositions d'un même panier ne
	 * peuvent pas commencer le même jour, et le cas en pose lui-même plusieurs.
	 */
	protected function getFreeDate(\product\Product $eProduct, int $offset = 0): string {

		$eSale = Sale::model()
			->select(['deliveredAt'])
			->whereCompositionOf($eProduct)
			->sort(['deliveredAt' => SORT_DESC])
			->get();

		$last = $eSale->empty() ? date('Y-m-d') : max($eSale['deliveredAt'], date('Y-m-d'));

		return date('Y-m-d', strtotime($last.' + '.(7 + $offset).' days'));

	}

	/**
	 * La composition courante du panier du cas, posée puis relue telle que l'API la rend.
	 *
	 * Elle se pose par l'API et non par le Lib : c'est `CompositionLib` qui dérive le profil, le
	 * statut de préparation et la fin de la composition précédente, et un panier construit à la main
	 * n'aurait aucune de ces valeurs.
	 */
	protected function getComposition(): Sale {

		return $this->once('composition', function() {

			$create = $this->createComposition();

			$this->assertEquals(201, $create['status'], 'la composition du décor est créée');

			return Sale::model()
				->select(['id', 'compositionOf', 'deliveredAt', 'compositionEndAt'])
				->whereId($create['body']['id'])
				->get();

		});

	}

	/** Le corps d'un ingrédient, tel que productsList l'attend : toutes les propriétés construites. */
	private function getItem(array $override = []): array {

		return $override + [
			'product' => $this->getProduct()['id'],
			'nature' => Item::GOOD,
			'organic' => Item::NO,
			'qualities' => [],
			'name' => NULL,
			'packaging' => NULL,
			'locked' => Item::PRICE,
			'unit' => NULL,
			'unitPrice' => 2.0,
			'unitPriceInitial' => NULL,
			'number' => 3,
			'price' => NULL,
			'vatRate' => 5.5
		];

	}

	/** Une composition neuve, dans le futur : aucune vente livrée n'en dépend encore. */
	private function createComposition(array $override = []): array {

		$eProduct = $this->getProductComposition();

		return $this->callApi('POST', 'composition', body: $override + [
			'product' => $eProduct['id'],
			'deliveredAt' => $this->getFreeDate($eProduct),
			'productsList' => [$this->getItem()]
		]);

	}

	public function testList(): void {

		$this->getComposition();

		// Le total réel de la structure est ce que la liste doit rendre ; il ne peut pas être vide,
		// puisque le cas vient d'y poser la sienne.
		$expected = Sale::model()
			->whereStructure($this->eStructure)
			->whereProfile(Sale::COMPOSITION)
			->count();

		$this->assertTrue($expected > 0, 'la composition posée compte dans le total de la structure');

		$response = $this->callApi('GET', 'compositionList', get: ['limit' => 100]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals($expected, $response['body']['count']);

	}

	/** Une vente n'est pas une composition : la ressource ne rend que le profil qu'elle nomme. */
	public function testListExcludesOtherProfiles(): void {

		$this->getComposition();

		$response = $this->callApi('GET', 'compositionList', get: ['limit' => 100]);

		$ids = array_column($response['body']['list'], 'id');

		$this->assertTrue(count($ids) > 0);

		$nOther = Sale::model()
			->whereId('IN', $ids)
			->whereProfile('!=', Sale::COMPOSITION)
			->count();

		$this->assertEquals(0, $nOther);

		// Le contrôle sait trouver : les deux profils que la liste doit écarter sont posés par le cas.
		$this->assertTrue(
			Sale::model()
				->whereId('IN', [$this->createSale()['id'], $this->createMarket()['id']])
				->whereProfile('IN', [Sale::SALE, Sale::MARKET])
				->count() === 2
		);

	}

	/** Les compositions se lisent panier par panier : c'est l'usage, la structure en suit plusieurs. */
	public function testListByProduct(): void {

		$this->getComposition();

		$eProduct = $this->getProductComposition();

		$expected = Sale::model()
			->whereStructure($this->eStructure)
			->whereProfile(Sale::COMPOSITION)
			->whereCompositionOf($eProduct)
			->count();

		$this->assertTrue($expected > 0, 'le panier du cas porte la composition qu\'il a posée');

		$response = $this->callApi('GET', 'compositionList', get: ['product' => $eProduct['id'], 'limit' => 100]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals($expected, $response['body']['count']);

		foreach($response['body']['list'] as $composition) {
			$this->assertEquals($eProduct['id'], $composition['product']);
		}

	}

	/** Les ingrédients alourdiraient la liste sans servir : ils ne sortent que sur composition/{id}. */
	public function testListHasNoItems(): void {

		$this->getComposition();

		$response = $this->callApi('GET', 'compositionList', get: ['limit' => 20]);

		$this->assertTrue(count($response['body']['list']) > 0);

		// Le contrôle porte : une composition listée a des ingrédients, que la liste doit taire
		$this->assertTrue(array_sum(array_column($response['body']['list'], 'itemsCount')) > 0, 'une composition listée porte des ingrédients');

		foreach($response['body']['list'] as $composition) {
			$this->assertFalse(array_key_exists('items', $composition));
			$this->assertTrue(array_key_exists('itemsCount', $composition));
		}

	}

	public function testRead(): void {

		$eSale = $this->getComposition();

		$this->assertTrue($eSale->notEmpty());

		$response = $this->callApi('GET', 'composition/{id}', get: ['id' => $eSale['id']]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals($eSale['id'], $response['body']['id'] ?? NULL);
		$this->assertEquals($eSale['compositionOf']['id'], $response['body']['product'] ?? NULL);
		$this->assertEquals($eSale['deliveredAt'], $response['body']['deliveredAt'] ?? NULL);
		$this->assertEquals($eSale['compositionEndAt'], $response['body']['endAt'] ?? NULL);

		// Une composition n'est pas une vente : rien de ce qui fait une vente ne la décrit
		$this->assertFalse(array_key_exists('customer', $response['body']));
		$this->assertFalse(array_key_exists('discountPercent', $response['body']));
		$this->assertFalse(array_key_exists('payments', $response['body']));
		$this->assertFalse(array_key_exists('preparationStatus', $response['body']));

	}

	public function testReadEmbedsItems(): void {

		$eSale = $this->getComposition();

		$response = $this->callApi('GET', 'composition/{id}', get: ['id' => $eSale['id']]);

		$nItem = Item::model()
			->whereSale($eSale)
			->count();

		$this->assertTrue($nItem > 0);
		$this->assertEquals($nItem, count($response['body']['items'] ?? []));
		$this->assertEquals($nItem, $response['body']['itemsCount'] ?? NULL);

		$ingredient = $response['body']['items'][0];

		$this->assertTrue(array_key_exists('name', $ingredient));
		$this->assertTrue(array_key_exists('number', $ingredient));
		// Un ingrédient de panier n'est ni facturé ni suivi : il n'a ni compte ni avancement
		$this->assertFalse(array_key_exists('accountNumber', $ingredient));
		$this->assertFalse(array_key_exists('status', $ingredient));

	}

	/** Une vente ordinaire ne se lit pas par la ressource des paniers, ni l'inverse. */
	public function testReadRejectsSale(): void {

		$eSale = $this->createSale();

		$this->assertEquals(404, $this->callApi('GET', 'composition/{id}', get: ['id' => $eSale['id']])['status']);
		$this->assertEquals(404, $this->callApi('GET', 'sale/{id}', get: ['id' => $this->getComposition()['id']])['status']);

	}

	public function testItemsList(): void {

		$eSale = $this->getComposition();

		$response = $this->callApi('GET', 'composition/{id}/itemsList', get: ['id' => $eSale['id'], 'limit' => 50]);

		$this->assertEquals(200, $response['status']);

		$nItem = Item::model()
			->whereSale($eSale)
			->count();

		$this->assertEquals($nItem, $response['body']['count']);

	}

	/**
	 * Une composition se crée avec son contenu, comme une vente avec ses lignes. Le client ne se
	 * fournit pas : le type et la TVA se dérivent du panier lui-même.
	 */
	public function testCreate(): void {

		$eProduct = $this->getProductComposition();
		$deliveredAt = $this->getFreeDate($eProduct);

		$create = $this->createComposition();

		$this->assertEquals(201, $create['status']);
		$this->assertEquals($eProduct['id'], $create['body']['product'] ?? NULL);
		$this->assertEquals($deliveredAt, $create['body']['deliveredAt'] ?? NULL);
		$this->assertEquals(1, $create['body']['itemsCount'] ?? NULL);
		// Le panier du décor est destiné aux particuliers : les prix saisis sont TTC
		$this->assertEquals(6.0, $create['body']['priceIncludingVat'] ?? NULL);

		$eSale = Sale::model()
			->select(['profile', 'preparationStatus', 'compositionOf', 'compositionEndAt'])
			->whereId($create['body']['id'])
			->get();

		$this->assertEquals(Sale::COMPOSITION, $eSale['profile']);
		$this->assertEquals(Sale::COMPOSITION, $eSale['preparationStatus']);
		// La dernière composition d'un panier n'a pas de fin
		$this->assertEquals(NULL, $eSale['compositionEndAt']);

	}

	/** Créer une composition referme la précédente la veille : les périodes ne se chevauchent pas. */
	public function testCreateClosesPreviousComposition(): void {

		$eProduct = $this->getProductComposition();

		// La composition que la seconde viendra refermer : c'est celle du décor, la seule ouverte.
		$this->getComposition();

		$ePrevious = Sale::model()
			->select(['id', 'deliveredAt'])
			->whereCompositionOf($eProduct)
			->whereCompositionEndAt(NULL)
			->get();

		$this->assertTrue($ePrevious->notEmpty(), 'la composition posée est ouverte tant qu\'aucune autre ne la suit');

		$deliveredAt = $this->getFreeDate($eProduct);

		$this->assertEquals(201, $this->createComposition()['status']);

		$response = $this->callApi('GET', 'composition/{id}', get: ['id' => $ePrevious['id']]);

		$this->assertEquals(
			date('Y-m-d', strtotime($deliveredAt.' - 1 day')),
			$response['body']['endAt'] ?? NULL
		);

	}

	/** Deux compositions d'un même panier ne peuvent pas commencer le même jour. */
	public function testCreateRejectsDuplicateDate(): void {

		$eSale = $this->getComposition();

		$response = $this->callApi('POST', 'composition', body: [
			'product' => $eSale['compositionOf']['id'],
			'deliveredAt' => $eSale['deliveredAt'],
			'productsList' => [$this->getItem()]
		]);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('Sale::deliveredAt.composition', $response['body'][0]['code'] ?? NULL);

	}

	/**
	 * Le passé ne se réécrit pas indéfiniment : au-delà de trente jours, les ventes livrées sous cette
	 * composition sont considérées comme acquises (SellingSetting::COMPOSITION_LOCKED).
	 */
	public function testCreateRejectsOldDate(): void {

		$response = $this->callApi('POST', 'composition', body: [
			'product' => $this->getProductComposition()['id'],
			'deliveredAt' => date('Y-m-d', strtotime('- 2 years')),
			'productsList' => [$this->getItem()]
		]);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('Sale::deliveredAt.compositionTooLate', $response['body'][0]['code'] ?? NULL);

	}

	/** Seul un produit composé a des compositions. */
	public function testCreateRejectsOrdinaryProduct(): void {

		$response = $this->callApi('POST', 'composition', body: [
			'product' => $this->getProduct()['id'],
			'deliveredAt' => date('Y-m-d'),
			'productsList' => []
		]);

		$this->assertEquals(404, $response['status']);
		$this->assertEquals('unknown_product', $response['body'][0]['code'] ?? NULL);

	}

	public function testCreateRejectsMissingProduct(): void {

		$response = $this->callApi('POST', 'composition', body: [
			'deliveredAt' => date('Y-m-d'),
			'productsList' => []
		]);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('missing_product', $response['body'][0]['code'] ?? NULL);

	}

	/** Un panier ne peut pas contenir un autre panier. */
	public function testCreateRejectsCompositionInComposition(): void {

		$eProduct = $this->getProductComposition();

		$response = $this->callApi('POST', 'composition', body: [
			'product' => $eProduct['id'],
			'deliveredAt' => $this->getFreeDate($eProduct),
			'productsList' => [$this->getItem(['product' => $eProduct['id']])]
		]);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('Item::product.composition', $response['body'][0]['code'] ?? NULL);

	}

	/** Déplacer une composition rouvre d'autant celle qui la précède. */
	public function testUpdateDeliveredAt(): void {

		$eProduct = $this->getProductComposition();

		$create = $this->createComposition();
		$this->assertEquals(201, $create['status']);

		$deliveredAt = $this->getFreeDate($eProduct, 7);

		$update = $this->callApi('PUT', 'composition/{id}', body: [
			'properties' => ['deliveredAt'],
			'deliveredAt' => $deliveredAt
		], get: ['id' => $create['body']['id']]);

		$this->assertEquals(200, $update['status']);
		$this->assertEquals($deliveredAt, $update['body']['deliveredAt'] ?? NULL);

	}

	public function testDelete(): void {

		$create = $this->createComposition();
		$this->assertEquals(201, $create['status']);

		$delete = $this->callApi('DELETE', 'composition/{id}', get: ['id' => $create['body']['id']]);

		$this->assertEquals(200, $delete['status']);
		$this->assertEquals(404, $this->callApi('GET', 'composition/{id}', get: ['id' => $create['body']['id']])['status']);

	}

	/** Une composition trop ancienne ne se supprime plus : les ventes livrées sous elle sont acquises. */
	public function testDeleteRejectsOldComposition(): void {

		// Relue en entier : `SaleLib::update()` exige `secured` et `closed` de toute vente qu'il écrit,
		// et la sélection du décor ne porte que ce que les autres cas comparent.
		$eSale = SaleLib::getById($this->getComposition()['id']);

		// La date se recule après coup : l'API refuserait de créer directement une composition aussi
		// ancienne (`compositionTooLate`), qui est précisément l'état que ce cas doit atteindre.
		$eSale['deliveredAt'] = date('Y-m-d', strtotime('- '.(SellingSetting::COMPOSITION_LOCKED + 1).' days'));

		SaleLib::update($eSale, ['deliveredAt']);

		$response = $this->callApi('DELETE', 'composition/{id}', get: ['id' => $eSale['id']]);

		$this->assertEquals(412, $response['status']);
		$this->assertEquals('accept_delete', $response['body'][0]['code'] ?? NULL);

	}

	public function testAddProducts(): void {

		$create = $this->createComposition();
		$this->assertEquals(201, $create['status']);

		$response = $this->callApi('PATCH', 'composition/{id}/addProducts', body: [
			'productsList' => [$this->getItem(['unitPrice' => 4.0, 'number' => 1])]
		], get: ['id' => $create['body']['id']]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals(2, $response['body']['itemsCount'] ?? NULL);
		$this->assertEquals(10.0, $response['body']['priceIncludingVat'] ?? NULL);

	}

	/**
	 * Le cas qui distingue une composition d'une vente : la toucher réécrit le contenu des paniers déjà
	 * vendus sur la période qu'elle couvre (SaleLib::recalculateComposition()). C'est ce qui justifie
	 * qu'elle se referme au bout de trente jours, et ce qu'un appelant doit savoir avant d'écrire.
	 */
	public function testAddProductsRewritesDeliveredSales(): void {

		$eProduct = $this->getProductComposition();

		$composition = $this->createComposition();
		$this->assertEquals(201, $composition['status']);

		// Sans remise : le total de la vente doit rester lisible après réécriture du panier, et le client
		// principal du décor en porte une de 25 %.
		$eCustomer = $this->getCustomerOther();

		$this->assertEquals(0, $eCustomer['discount'], 'le client du cas ne porte aucune remise');

		// Livrée après l'entrée en vigueur de la composition, donc couverte par elle
		$sale = $this->callApi('POST', 'sale', body: [
			'customer' => $eCustomer['id'],
			'deliveredAt' => date('Y-m-d', strtotime($composition['body']['deliveredAt'].' + 1 day')),
			'shipping' => NULL,
			'preparationStatus' => Sale::DRAFT,
			'productsList' => [$this->getItem(['product' => $eProduct['id'], 'unitPrice' => 12.0, 'number' => 1])]
		]);

		$this->assertEquals(201, $sale['status']);

		$line = $sale['body']['items'][0];

		$this->assertEquals($composition['body']['id'], $line['composition'] ?? NULL);
		$this->assertEquals(1, count($line['ingredients'] ?? []));

		$this->assertEquals(200, $this->callApi('PATCH', 'composition/{id}/addProducts', body: [
			'productsList' => [$this->getItem(['unitPrice' => 4.0, 'number' => 1])]
		], get: ['id' => $composition['body']['id']])['status']);

		$reread = $this->callApi('GET', 'sale/{id}', get: ['id' => $sale['body']['id']]);

		$this->assertEquals(2, count($reread['body']['items'][0]['ingredients'] ?? []));
		// Le prix de la vente ne bouge pas : seule la répartition du panier a changé
		$this->assertEquals(12.0, $reread['body']['priceIncludingVat'] ?? NULL);

	}

}
?>
