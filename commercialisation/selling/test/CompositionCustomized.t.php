<?php
namespace selling;

/**
 * Le panier personnalisé d'une vente : la structure retire un produit du panier, en change la quantité ou en ajoute
 * un, pour cette vente seule (`ItemLib::deleteIngredient()`, `updateIngredientNumber()`, `createIngredient()`).
 *
 * Le premier geste pose `customized`, le prix du panier ne change pas et ses produits s'en partagent les montants. La
 * composition ne réécrit plus ses produits, ni quand elle change (`SaleLib::recalculateComposition()`), ni quand le
 * nombre de paniers change (`ItemLib::update()`, au prorata). « Revenir à la composition » (`ItemLib::uncustomize()`)
 * éteint la marque et reprend la composition.
 *
 * Le panier, ses produits, le client, les compositions et la vente sont créés par l'API, le geste réel, sur une
 * structure du décor qui n'en porte aucun.
 *
 * Isolation : une transaction par méthode, annulée en tearDown().
 *
 * Lancement : dev/test package=selling file=CompositionCustomized
 */
class CompositionCustomizedTest extends \dev\ApiTest {

	protected function getTransactionModel(): \ModuleModel {
		return new SaleModel();
	}

	/** Retirer un produit pose la marque, garde le prix du panier, et le dernier produit ne se retire pas. */
	public function testDeleteIngredient(): void {

		[$eProductComposition, $cProduct, $day] = $this->getDecor();

		$this->postComposition($eProductComposition, $day, $cProduct);

		$eItem = $this->orderComposition($eProductComposition, $day);
		$price = $eItem['price'];

		$cItemIngredient = $this->getIngredients($eItem);
		$this->assertEquals(3, $cItemIngredient->count());

		ItemLib::deleteIngredient($eItem, $cItemIngredient->first());

		$eItem = $this->getItem($eItem);

		$this->assertTrue($eItem['customized'], 'Le premier geste pose la marque');
		$this->assertEquals($price, $eItem['price'], 'Le prix du panier ne change pas');
		$this->assertEquals(2, $this->getIngredients($eItem)->count());
		$this->assertIngredientsMatch($eItem);

		ItemLib::deleteIngredient($eItem, $this->getIngredients($eItem)->first());

		$fw = new \FailWatch();

		ItemLib::deleteIngredient($eItem, $this->getIngredients($eItem)->first());

		$this->assertTrue($fw->has('Item::ingredientLast'), 'Le dernier produit ne se retire pas');
		$this->assertEquals(1, $this->getIngredients($eItem)->count());

	}

	/** Changer une quantité pose la marque, et la part du produit dans le prix du panier suit sa quantité. */
	public function testUpdateIngredientNumber(): void {

		[$eProductComposition, $cProduct, $day] = $this->getDecor();

		$this->postComposition($eProductComposition, $day, $cProduct);

		$eItem = $this->orderComposition($eProductComposition, $day);

		$eItemIngredient = $this->getIngredients($eItem)->first();
		$shareBefore = $eItemIngredient['price'] / $eItem['price'];

		ItemLib::updateIngredientNumber($eItem, $eItemIngredient, $eItemIngredient['number'] * 2);

		$eItem = $this->getItem($eItem);
		$eItemIngredientAfter = $this->getIngredients($eItem)[$eItemIngredient['id']];

		$this->assertTrue($eItem['customized']);
		$this->assertEquals($eItemIngredient['number'] * 2, $eItemIngredientAfter['number']);
		$this->assertTrue($eItemIngredientAfter['price'] / $eItem['price'] > $shareBefore, 'La part du produit grandit avec sa quantité');
		$this->assertIngredientsMatch($eItem);

	}

	/** Ajouter un produit absent de la composition pose la marque, sans changer le prix du panier. */
	public function testCreateIngredient(): void {

		[$eProductComposition, $cProduct, $day] = $this->getDecor();

		$this->postComposition($eProductComposition, $day, $cProduct);

		$eItem = $this->orderComposition($eProductComposition, $day);
		$price = $eItem['price'];

		$eProductAdded = \product\ProductLib::getById($this->createProduct('Test ingrédient ajouté', \product\Product::OTHER)['id']);

		ItemLib::createIngredient($eItem, $eProductAdded, 2.0);

		$eItem = $this->getItem($eItem);
		$cItemIngredient = $this->getIngredients($eItem);

		$this->assertTrue($eItem['customized']);
		$this->assertEquals($price, $eItem['price']);
		$this->assertEquals(4, $cItemIngredient->count());
		$this->assertEquals(1, $cItemIngredient->find(fn($e) => $e['product']->is($eProductAdded) and (float)$e['number'] === 2.0)->count());
		$this->assertIngredientsMatch($eItem);

		// Le même ajout envoyé deux fois ne double pas le produit
		$fw = new \FailWatch();

		ItemLib::createIngredient($this->getItem($eItem), $eProductAdded, 2.0);

		$this->assertTrue($fw->has('Item::ingredientDuplicate'));
		$this->assertEquals(4, $this->getIngredients($eItem)->count());

	}

	/**
	 * Deux envois du même ajout, de deux onglets ou deux appareils : le second attend le verrou de la ligne du panier, puis
	 * lit sous ce verrou le produit que le premier a écrit, et il est refusé. Le relevé des requêtes (`Database::getStatements()`)
	 * ne garde que les requêtes rejouées : le verrou posé par chacun des deux envois s'y trouve, avant la garde verrouillée.
	 */
	public function testCreateIngredientTwiceUnderLock(): void {

		[$eProductComposition, $cProduct, $day] = $this->getDecor();

		$this->postComposition($eProductComposition, $day, $cProduct);

		$eItem = $this->orderComposition($eProductComposition, $day);
		$eProductAdded = \product\ProductLib::getById($this->createProduct('Test ingrédient ajouté', \product\Product::OTHER)['id']);

		\Database::setServerTiming(TRUE);

		try {

			ItemLib::createIngredient($this->getItem($eItem), $eProductAdded, 2.0);

			$fw = new \FailWatch();

			ItemLib::createIngredient($this->getItem($eItem), $eProductAdded, 2.0);

			$statements = \Database::getStatements();

		} finally {
			\Database::setServerTiming(FALSE);
		}

		$this->assertTrue($fw->has('Item::ingredientDuplicate'), 'Le second ajout est refusé');
		$this->assertEquals(4, $this->getIngredients($eItem)->count(), 'Le produit n\'est pas doublé');

		$locks = array_filter($statements, fn(array $statement) => (
			preg_match('/sellingItem.*`id` = '.$eItem['id'].'\b.*FOR UPDATE/s', $statement['statement']) === 1 and
			$statement['executions'] >= 2
		));

		$this->assertEquals(1, count($locks), 'Les deux envois verrouillent la ligne du panier : '.json_encode(array_column($statements, 'statement')));

	}

	/** Une composition modifiée réécrit les paniers qui la suivent, et rattache sans y toucher un panier personnalisé. */
	public function testRecalculateComposition(): void {

		[$eProductComposition, $cProduct, $day] = $this->getDecor();

		$next = date('Y-m-d', strtotime($day.' + 7 days'));

		$this->postComposition($eProductComposition, $day, new \Collection([$cProduct[0], $cProduct[1]]));

		$eItemFollowing = $this->orderComposition($eProductComposition, $next);
		$eItemCustomized = $this->orderComposition($eProductComposition, $next);

		ItemLib::deleteIngredient($eItemCustomized, $this->getIngredients($eItemCustomized)->first());

		$compositionNext = $this->postComposition($eProductComposition, $next, $cProduct);

		$this->assertEquals(3, $this->getIngredients($eItemFollowing)->count(), 'Le panier qui suit la composition prend ses trois produits');
		$this->assertEquals(1, $this->getIngredients($eItemCustomized)->count(), 'Le panier personnalisé garde son contenu');
		$this->assertEquals($compositionNext, $this->getItem($eItemCustomized)['composition']['id'], 'Le panier personnalisé se rattache à la nouvelle composition');

		// Revenir à la composition reprend la composition rattachée
		ItemLib::uncustomize($this->getItem($eItemCustomized));

		$eItemCustomized = $this->getItem($eItemCustomized);

		$this->assertFalse($eItemCustomized['customized']);
		$this->assertEquals(3, $this->getIngredients($eItemCustomized)->count());
		$this->assertIngredientsMatch($eItemCustomized);

	}

	/** Le nombre de paniers d'une ligne personnalisée change : les quantités suivent au prorata, le contenu reste. */
	public function testUpdateNumberProrata(): void {

		[$eProductComposition, $cProduct, $day] = $this->getDecor();

		$this->postComposition($eProductComposition, $day, $cProduct);

		$eItem = $this->orderComposition($eProductComposition, $day);

		ItemLib::deleteIngredient($eItem, $this->getIngredients($eItem)->first());

		$cItemIngredientBefore = $this->getIngredients($eItem);

		$eItem = ItemLib::getById($eItem['id']);
		$eItem['number'] = $eItem['number'] * 2;

		ItemLib::update($eItem, ['number']);

		$eItem = $this->getItem($eItem);
		$cItemIngredientAfter = $this->getIngredients($eItem);

		$this->assertTrue($eItem['customized']);
		$this->assertEquals($cItemIngredientBefore->getIds(), $cItemIngredientAfter->getIds(), 'Les mêmes produits, sans rien recréer');

		foreach($cItemIngredientBefore as $id => $eItemIngredientBefore) {
			$this->assertEquals(round($eItemIngredientBefore['number'] * 2, 4), round($cItemIngredientAfter[$id]['number'], 4), 'Quantité au prorata');
		}

		$this->assertIngredientsMatch($eItem);

	}

	/**
	 * Au changement du nombre de paniers, un produit vendu à l'unité s'arrondit à l'unité, sans tomber sous une, et un
	 * produit au poids garde le prorata exact (retour du 2026-12-05).
	 */
	public function testUpdateNumberRoundsUnits(): void {

		[$eProductComposition, $cProduct, $day] = $this->getDecor();

		$this->postComposition($eProductComposition, $day, $cProduct);

		$eItem = $this->orderComposition($eProductComposition, $day);

		$eItemIngredient = $this->getIngredients($eItem)->first();
		ItemLib::updateIngredientNumber($eItem, $eItemIngredient, 1.0);

		$eItem = ItemLib::getById($eItem['id']);
		$eItem['number'] = 3;

		ItemLib::update($eItem, ['number']);

		$this->assertEquals(2.0, round($this->getIngredients($eItem)[$eItemIngredient['id']]['number'], 4), '1 pièce pour 2 paniers devient 2 pièces pour 3, et non 1,5');

		$eUnitPiece = new \product\Unit(['id' => 1, 'type' => \product\Unit::INTEGER]);
		$eUnitKg = new \product\Unit(['id' => 2, 'type' => \product\Unit::DECIMAL]);

		$this->assertEquals(1.5, ItemLib::getScaledIngredientNumber(new Item(['number' => 1.0, 'packaging' => NULL, 'unit' => $eUnitKg]), 1.5), 'Au poids, le prorata exact');
		$this->assertEquals(1.0, ItemLib::getScaledIngredientNumber(new Item(['number' => 1.0, 'packaging' => NULL, 'unit' => $eUnitPiece]), 0.4), 'Jamais sous une unité');
		$this->assertEquals(4.0, ItemLib::getScaledIngredientNumber(new Item(['number' => 2.0, 'packaging' => NULL, 'unit' => new \product\Unit()]), 2.0), 'Sans unité, une pièce');
		$this->assertEquals(4.0, ItemLib::getScaledIngredientNumber(new Item(['number' => 2.0, 'packaging' => 0.5, 'unit' => $eUnitPiece]), 1.75), 'L\'arrondi porte sur la quantité affichée, colisage compris : 1,75 donne 2, soit 4 colis de 0,5');

	}

	/**
	 * La saisie au pavé efface la ligne et la recrée (`ItemLib::checkNewItems()`, `updateSaleCollection()`) : un panier
	 * personnalisé y garde sa marque et ses produits, au prorata du nombre posté.
	 */
	public function testKeypadKeepsCustomized(): void {

		[$eProductComposition, $cProduct, $day] = $this->getDecor();

		$this->postComposition($eProductComposition, $day, $cProduct);

		$eItem = $this->orderComposition($eProductComposition, $day);

		ItemLib::deleteIngredient($eItem, $this->getIngredients($eItem)->first());

		$cItemIngredientBefore = $this->getIngredients($eItem);
		$eItem = $this->getItem($eItem);
		$id = $eItem['id'];

		// Les champs que la feuille du pavé poste vers doUpdateMerchant (ItemKeypadTest::testSheetPost())
		$post = [
			'type' => [$id => 'standalone'],
			'locked' => [$id => Item::PRICE],
			'number' => [$id => (string)($eItem['number'] * 2)],
			'unitPrice' => [$id => (string)$eItem['unitPrice']],
			'unitPriceDiscount' => [$id => ''],
			'price' => [$id => ''],
		];

		$eSale = SaleLib::getById($eItem['sale']['id']);

		// Le droit d'écrire, que la page juge (`assertWrite`), n'est pas l'objet du test
		$fw = new \FailWatch();
		$cItemSale = ItemLib::checkNewItems($eSale, $post);
		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		ItemLib::updateSaleCollection($eSale, $cItemSale);

		$eItem = $this->getItem($eItem);
		$cItemIngredientAfter = $this->getIngredients($eItem);

		$this->assertTrue($eItem['customized'], 'La marque reste');
		$this->assertEquals($cItemIngredientBefore->getIds(), $cItemIngredientAfter->getIds(), 'Les produits restent, sans repartir de la composition');

		foreach($cItemIngredientBefore as $id => $eItemIngredientBefore) {
			$this->assertEquals(round($eItemIngredientBefore['number'] * 2, 4), round($cItemIngredientAfter[$id]['number'], 4), 'Quantité au prorata');
		}

		$this->assertIngredientsMatch($eItem);

	}

	/** Un panier suivi par sa composition reprend ses produits quand son nombre change, comme avant. */
	public function testUpdateNumberFollowing(): void {

		[$eProductComposition, $cProduct, $day] = $this->getDecor();

		$this->postComposition($eProductComposition, $day, $cProduct);

		$eItem = $this->orderComposition($eProductComposition, $day);

		$eItem = ItemLib::getById($eItem['id']);
		$eItem['number'] = $eItem['number'] * 2;

		ItemLib::update($eItem, ['number']);

		$this->assertFalse($this->getItem($eItem)['customized']);
		$this->assertEquals(3, $this->getIngredients($eItem)->count());
		$this->assertIngredientsMatch($this->getItem($eItem));

	}

	/** Seul le panier d'une vente ordinaire se personnalise, pas un de ses produits. */
	public function testAcceptCustomize(): void {

		[$eProductComposition, $cProduct, $day] = $this->getDecor();

		$this->postComposition($eProductComposition, $day, $cProduct);

		$eItem = ItemLib::getById($this->orderComposition($eProductComposition, $day)['id']);

		$this->assertTrue($eItem->acceptCustomize());
		$this->assertFalse(ItemLib::getById($this->getIngredients($eItem)->first()['id'])->acceptCustomize(), 'Un produit du panier ne se personnalise pas');

		// Un panier rendu, posé en direct comme un retour saisi dans la vente
		Item::model()->update($eItem, ['number' => -1.0]);
		$this->assertFalse(ItemLib::getById($eItem['id'])->acceptCustomize(), 'Un panier rendu ne se personnalise pas');

	}

	/** Le panier ne reçoit qu'un produit que la vente propose. */
	public function testAcceptIngredient(): void {

		[$eProductComposition, $cProduct, $day] = $this->getDecor();

		$this->postComposition($eProductComposition, $day, $cProduct);

		$eItem = ItemLib::getById($this->orderComposition($eProductComposition, $day)['id']);
		$eProduct = \product\ProductLib::getById($this->createProduct('Test ingrédient ajouté', \product\Product::OTHER)['id']);

		$this->assertTrue($eItem->acceptIngredient($eProduct));
		$this->assertFalse($eItem->acceptIngredient(\product\ProductLib::getById($eProductComposition['id'])), 'Pas un produit composé');

		// Désactivé en direct : seul le statut compte ici
		\product\Product::model()->update($eProduct, ['status' => \product\Product::INACTIVE]);
		$this->assertFalse($eItem->acceptIngredient(\product\ProductLib::getById($eProduct['id'])), 'Pas un produit désactivé');

		\product\Product::model()->update($eProduct, ['status' => \product\Product::ACTIVE, 'variants' => 2]);
		$this->assertFalse($eItem->acceptIngredient(\product\ProductLib::getById($eProduct['id'])), 'Pas un produit à variantes');

		\product\Product::model()->update($eProduct, ['variants' => 0, 'private' => FALSE]);
		$this->assertFalse($eItem->acceptIngredient(\product\ProductLib::getById($eProduct['id'])), 'Pas un produit hors du type de la vente');

	}

	/** Un avoir rend ce qui a été vendu : son panier reprend le contenu personnalisé, au prorata du nombre rendu (décidé le 2026-12-05). */
	public function testCreditNoteKeepsCustomized(): void {

		[$eProductComposition, $cProduct, $day] = $this->getDecor();

		$this->postComposition($eProductComposition, $day, $cProduct);

		$eItem = $this->orderComposition($eProductComposition, $day);

		ItemLib::deleteIngredient($eItem, $this->getIngredients($eItem)->first());

		$cItemIngredientOrigin = $this->getIngredients($eItem);

		// Un panier rendu sur les deux vendus, posté comme le panneau de l'avoir le poste
		$line = $this->getLine($eProductComposition, 20.0);
		$input = ['deliveredAt' => $day, 'preparationStatus' => Sale::DELIVERED];

		foreach($line as $property => $value) {
			$input[$property][0] = $value;
		}

		$fw = new \FailWatch();
		$eSaleCreditNote = SaleLib::buildCreditNote(SaleLib::getById($eItem['sale']['id']), $input);
		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		SaleLib::creditNote($eSaleCreditNote);

		$eItemCredit = Item::model()
			->select(['id'])
			->whereSale($eSaleCreditNote)
			->whereProduct($eProductComposition)
			->get();

		$eItemCredit = $this->getItem($eItemCredit);
		$cItemIngredientCredit = $this->getIngredients($eItemCredit);

		$this->assertTrue($eItemCredit['customized'], 'Le panier de l\'avoir est personnalisé');
		$this->assertEquals(
			$cItemIngredientOrigin->getColumnCollection('product')->getIds(),
			$cItemIngredientCredit->getColumnCollection('product')->getIds(),
			'Les produits vendus, pas ceux de la composition'
		);

		$quantities = [];

		foreach($cItemIngredientCredit as $eItemIngredient) {
			$quantities[$eItemIngredient['product']['id']] = round($eItemIngredient['number'], 4);
		}

		foreach($cItemIngredientOrigin as $eItemIngredient) {
			$this->assertEquals(round(-$eItemIngredient['number'] / 2, 4), $quantities[$eItemIngredient['product']['id']], 'Un panier sur deux, rendu');
		}

		$this->assertIngredientsMatch($eItemCredit);

	}

	/** Une vente dupliquée est une autre livraison : son panier repart de la composition, sans la marque (décidé le 2026-12-05). */
	public function testDuplicateStartsFromComposition(): void {

		[$eProductComposition, $cProduct, $day] = $this->getDecor();

		$this->postComposition($eProductComposition, $day, $cProduct);

		$eItem = $this->orderComposition($eProductComposition, $day);

		ItemLib::deleteIngredient($eItem, $this->getIngredients($eItem)->first());

		$this->assertTrue(ItemLib::hasCustomized(SaleLib::getById($eItem['sale']['id'])), 'Le panneau de duplication prévient');

		$line = $this->getLine($eProductComposition, 20.0);
		$input = ['deliveredAt' => $day, 'preparationStatus' => Sale::CONFIRMED, 'source' => 'sale-direct'];

		foreach($line as $property => $value) {
			$input[$property][0] = $value;
		}

		$fw = new \FailWatch();
		$eSaleDuplicate = SaleLib::buildDuplicate(SaleLib::getById($eItem['sale']['id']), $input);
		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		SaleLib::duplicate($eSaleDuplicate);

		$eItemDuplicate = $this->getItem(Item::model()
			->select(['id'])
			->whereSale($eSaleDuplicate)
			->whereProduct($eProductComposition)
			->get());

		$this->assertFalse($eItemDuplicate['customized'], 'Pas de marque');
		$this->assertFalse(ItemLib::hasCustomized($eSaleDuplicate), 'La copie ne prévient plus');
		$this->assertEquals(3, $this->getIngredients($eItemDuplicate)->count(), 'Les trois produits de la composition');

	}

	/**
	 * Le récapitulatif nomme chaque panier personnalisé avec son contenu, sans le comparer à la composition, qui a pu
	 * changer depuis (retour du 2026-12-05).
	 */
	public function testSummaryCustomized(): void {

		[$eProductComposition, $cProduct, $day] = $this->getDecor();

		$this->postComposition($eProductComposition, $day, $cProduct);

		$eItem = $this->orderComposition($eProductComposition, $day);

		$ingredients = [];

		foreach($this->getIngredients($eItem) as $eItemIngredient) {
			$ingredients[] = $eItemIngredient;
		}

		[$eItemRemoved, $eItemChanged] = $ingredients;

		ItemLib::deleteIngredient($eItem, $eItemRemoved);
		ItemLib::updateIngredientNumber($this->getItem($eItem), $eItemChanged, 7.0);

		$eProductAdded = \product\ProductLib::getById($this->createProduct('Test ingrédient ajouté', \product\Product::OTHER)['id']);
		ItemLib::createIngredient($this->getItem($eItem), $eProductAdded, 0.5);

		$cItemSummary = ItemLib::extractSummaryBySales(new \Collection([SaleLib::getById($eItem['sale']['id'])]));
		$eItemSummary = $cItemSummary->find(fn(Item $e) => $e['composition']->notEmpty())->first();

		$this->assertEquals(1, $eItemSummary['cItemCustomized']->count(), 'Le récapitulatif nomme le panier personnalisé');

		$eItemCustomized = $eItemSummary['cItemCustomized']->first();
		$products = $eItemCustomized['cItemIngredient']->getColumnCollection('product')->getIds();

		sort($products);

		$expected = [$eItemChanged['product']['id'], $ingredients[2]['product']['id'], $eProductAdded['id']];
		sort($expected);

		$this->assertEquals($expected, $products, 'Son contenu, sans le produit retiré');
		$this->assertFalse(str_contains(new PdfUi()->getItemCustomized($eItemSummary), 'util-strikethrough'), 'Le document remis au producteur ne barre rien');

	}

	/**
	 * « Total à récolter » ouvre le récapitulatif sur ses produits, sans toucher la vue des compositions que la personne a
	 * choisie (retour du 2026-12-05) : la vue demandée vaut pour la lecture seule.
	 */
	public function testSummaryDisplay(): void {

		[$eProductComposition, $cProduct, $day] = $this->getDecor();

		$this->postComposition($eProductComposition, $day, $cProduct);

		$eItem = $this->orderComposition($eProductComposition, $day);
		$cSale = new \Collection([$eItem['sale']['id'] => SaleLib::getById($eItem['sale']['id'])]);
		$eStructure = $eItem['structure'];

		$view = $eStructure->getView('viewAnalyzeComposition');

		$ingredients = array_keys(ItemLib::getProductsBySales($eStructure, $cSale, \structure\Member::INGREDIENT)->getArrayCopy());
		$compositions = array_keys(ItemLib::getProductsBySales($eStructure, $cSale, \structure\Member::COMPOSITION)->getArrayCopy());

		sort($ingredients);
		$expected = $this->getIngredients($eItem)->getColumnCollection('product')->getIds();
		sort($expected);

		$this->assertEquals($expected, $ingredients, 'Les produits du panier, sans le panier');
		$this->assertEquals([$eProductComposition['id']], $compositions, 'Le panier, sans ses produits');
		$this->assertEquals($view, $eStructure->getView('viewAnalyzeComposition'), 'La vue choisie ne change pas');

	}

	/** Une quantité nulle se refuse par son propre message : un produit retiré a sa croix. */
	public function testIngredientNumberZero(): void {

		[$eProductComposition, $cProduct, $day] = $this->getDecor();

		$this->postComposition($eProductComposition, $day, $cProduct);

		$eItem = $this->orderComposition($eProductComposition, $day);

		$fw = new \FailWatch();

		try {
			ItemLib::buildIngredientQuantity($eItem, ['number' => '0']);
		} catch(\FailAction) {
		}

		$this->assertTrue($fw->has('Item::ingredientNumber'), json_encode($fw->get()));
		$this->assertEquals('number', $fw->get()[0][3], 'Le refus se lit sous le champ de la quantité (glaçon toxique du 2026-12-05)');

	}

	/**
	 * Une composition refuse une quantité négative, sur la ligne qui la porte ; une quantité positive passe (glaçon
	 * toxique du 2026-12-05).
	 */
	public function testCompositionNegativeNumber(): void {

		[$eProductComposition, $cProduct] = $this->getDecor();

		$line = $this->getLine($cProduct->first(), 3.0);
		$line['number'] = -3;

		$response = $this->callApi('POST', 'composition', body: [
			'product' => $eProductComposition['id'],
			'deliveredAt' => \Clock::date(),
			'productsList' => [$line]
		]);

		$this->assertEquals(400, $response['status'], json_encode($response['body']));
		$this->assertTrue(str_contains(json_encode($response['body']), 'Item::number.composition'), json_encode($response['body']));

		$line['number'] = 3;

		$response = $this->callApi('POST', 'composition', body: [
			'product' => $eProductComposition['id'],
			'deliveredAt' => \Clock::date(),
			'productsList' => [$line]
		]);

		$this->assertEquals(201, $response['status'], json_encode($response['body']));

	}

	/**
	 * Un panier ne se vend ni ne se crée à prix négatif ; un autre produit garde le prix libre qu'il avait avant le type
	 * Panier (glaçon toxique du 2026-12-05).
	 */
	public function testBasketNegativePrice(): void {

		$response = $this->callApi('POST', 'product', body: $this->getProductBody('Test panier négatif', \product\Product::BASKET, \product\Product::PRIVATE, -5.0));

		$this->assertEquals(400, $response['status'], json_encode($response['body']));
		$this->assertTrue(str_contains(json_encode($response['body']), 'Product::privatePrice.negative'), json_encode($response['body']));

		$response = $this->callApi('POST', 'product', body: $this->getProductBody('Test produit négatif', \product\Product::OTHER, NULL, -5.0));

		$this->assertEquals(201, $response['status'], 'un autre produit, comme avant : '.json_encode($response['body']));

		$eProductBasket = $this->createProduct('Test panier vendu', \product\Product::BASKET, \product\Product::PRIVATE);

		$fw = new \FailWatch();

		$eProductUpdate = \product\ProductLib::getById($eProductBasket['id']);
		$eProductUpdate->build(['privatePrice'], ['privatePrice' => '-5'], new \PropertyList('update'));

		$this->assertTrue($fw->has('Product::privatePrice.negative'), 'un panier existant aussi : '.json_encode($fw->get()));

		$fw = new \FailWatch();

		$eProductUpdate = \product\ProductLib::getById($eProductBasket['id']);
		$eProductUpdate->build(['privatePrice', 'privatePriceDiscount'], ['privatePrice' => '10', 'privatePriceDiscount' => '-5'], new \PropertyList('update'));

		$this->assertTrue($fw->has('Product::privatePriceDiscount.negative'), 'ni par son prix remisé : '.json_encode($fw->get()));

		$eItem = new Item([
			'structure' => $this->eStructure,
			'sale' => new Sale(['type' => Customer::PRIVATE, 'taxes' => Sale::INCLUDING, 'hasVat' => TRUE, 'preparationStatus' => Sale::DRAFT, 'profile' => Sale::SALE]),
			'product' => \product\ProductLib::getById($eProductBasket['id']),
		]);

		$eItem->build(['unitPrice'], ['unitPrice' => '-5']);

		$this->assertTrue($fw->has('Item::unitPrice.basket'), json_encode($fw->get()));

		$fw = new \FailWatch();

		$eItem->build(['unitPrice', 'unitPriceDiscount'], ['unitPrice' => '10', 'unitPriceDiscount' => '-5']);

		$this->assertTrue($fw->has('Item::unitPriceDiscount.basket'), 'ni par son prix remisé : '.json_encode($fw->get()));

	}

	/** Les produits valent en somme le prix du panier et ses prix nets, une fois la vente recalculée. */
	private function assertIngredientsMatch(Item $eItem): void {

		SaleLib::recalculate(SaleLib::getById($eItem['sale']['id']));

		$eItem = $this->getItem($eItem);
		$cItemIngredient = $this->getIngredients($eItem);

		$this->assertTrue($cItemIngredient->notEmpty(), 'Le panier n\'a aucun produit');
		$this->assertEquals(round($eItem['price'], 2), round($cItemIngredient->sum('price'), 2), 'Prix');
		$this->assertEquals(round($eItem['netPriceExcludingVat'], 2), round($cItemIngredient->sum('netPriceExcludingVat'), 2), 'Hors taxes');
		$this->assertEquals(round($eItem['netPriceIncludingVat'], 2), round($cItemIngredient->sum('netPriceIncludingVat'), 2), 'Toutes taxes comprises');

	}

	private function getItem(Item $eItem): Item {

		// La ligne telle que la page la lit (`ItemPage`), que les gestes reçoivent
		return ItemLib::getById($eItem['id']);

	}

	private function getIngredients(Item $eItem): \Collection {

		return Item::model()
			->select(['id', 'product', 'number', 'packaging', 'price', 'netPriceExcludingVat', 'netPriceIncludingVat'])
			->whereIngredientOf($eItem)
			->sort(['id' => SORT_ASC])
			->getCollection(index: 'id');

	}

	/** Un panier neuf, trois produits à y mettre et le jour de sa première composition. */
	private function getDecor(): array {

		$eProductComposition = $this->createProduct('Test panier personnalisé', \product\Product::COMPOSITION, \product\Product::PRIVATE);

		$cProduct = new \Collection([
			$this->createProduct('Test ingrédient un', \product\Product::OTHER),
			$this->createProduct('Test ingrédient deux', \product\Product::OTHER),
			$this->createProduct('Test ingrédient trois', \product\Product::OTHER)
		]);

		return [$eProductComposition, $cProduct, \Clock::date()];

	}

	private function createProduct(string $name, string $profile, ?string $compositionVisibility = NULL): \product\Product {

		$response = $this->callApi('POST', 'product', body: $this->getProductBody($name, $profile, $compositionVisibility, 20.0));

		$this->assertEquals(201, $response['status'], json_encode($response['body']));

		return new \product\Product(['id' => $response['body']['id']]);

	}

	private function getProductBody(string $name, string $profile, ?string $compositionVisibility, float $privatePrice): array {

		return [
			'unit' => NULL, 'name' => $name, 'category' => NULL, 'profile' => $profile,
			'reference' => NULL, 'compositionVisibility' => $compositionVisibility, 'plant' => NULL,
			'variety' => NULL, 'packaging' => NULL, 'ingredients' => NULL,
			'frozen' => NULL, 'allergens' => NULL, 'distribution' => 'production', 'origin' => NULL,
			'additional' => NULL, 'description' => NULL, 'organic' => 'no', 'qualities' => [],
			'duplicateOf' => NULL, 'pro' => FALSE, 'private' => TRUE, 'proOrPrivate' => NULL,
			'proPrice' => NULL, 'proPriceDiscount' => NULL, 'proPackaging' => NULL, 'privatePrice' => $privatePrice,
			'privatePriceDiscount' => NULL, 'vat' => 'FR_VAT_NORMAL', 'proOrPrivatePrice' => NULL,
			'proAccountNumber' => NULL, 'privateAccountNumber' => NULL
		];

	}

	private function postComposition(\product\Product $eProductComposition, string $deliveredAt, \Collection $cProduct): int {

		$productsList = [];

		// Des prix différents, pour qu'un partage à parts égales se voie
		$unitPrices = [2.55, 1.30, 4.10];

		$position = 0;

		foreach($cProduct as $eProduct) {
			$productsList[] = $this->getLine($eProduct, $unitPrices[$position++ % 3]);
		}

		$response = $this->callApi('POST', 'composition', body: [
			'product' => $eProductComposition['id'],
			'deliveredAt' => $deliveredAt,
			'productsList' => $productsList
		]);

		$this->assertEquals(201, $response['status'], json_encode($response['body']));

		return $response['body']['id'];

	}

	/** Une vente de deux paniers, livrée le jour donné. */
	private function orderComposition(\product\Product $eProductComposition, string $deliveredAt): Item {

		$country = $this->eStructure['legalCountry']['id'];

		$customer = $this->callApi('POST', 'customer', body: [
			'category' => Customer::PRIVATE,
			'firstName' => 'Test',
			'lastName' => 'Panier personnalisé',
			'commercialName' => NULL,
			'name' => NULL,
			'legalName' => NULL,
			'contactName' => NULL,
			'deliveryCountry' => $country,
			'invoiceCountry' => $country,
			'walletEnabled' => FALSE,
			'invoiceStreet1' => NULL,
			'invoiceStreet2' => NULL,
			'invoicePostcode' => NULL,
			'invoiceCity' => NULL,
			'deliveryStreet1' => NULL,
			'deliveryStreet2' => NULL,
			'deliveryPostcode' => NULL,
			'deliveryCity' => NULL,
			'siret' => NULL,
			'vatNumber' => NULL,
			'vatApplication' => Customer::NORMAL,
			'electronicAddress' => NULL,
			'email' => NULL,
			'phone' => NULL,
			'defaultPaymentMethod' => NULL
		]);

		$this->assertEquals(201, $customer['status'], json_encode($customer['body']));

		$item = $this->getLine($eProductComposition, 20.0);
		$item['number'] = 2;

		$response = $this->callApi('POST', 'sale', body: [
			'customer' => $customer['body']['id'],
			'deliveredAt' => $deliveredAt,
			'shipping' => NULL,
			'preparationStatus' => Sale::CONFIRMED,
			'productsList' => [$item]
		]);

		$this->assertEquals(201, $response['status'], json_encode($response['body']));

		$eItem = Item::model()
			->select(['id'])
			->whereSale($response['body']['id'])
			->whereProduct($eProductComposition)
			->get();

		return $this->getItem($eItem);

	}

	private function getLine(\product\Product $eProduct, float $unitPrice): array {

		return [
			'product' => $eProduct['id'],
			'nature' => Item::GOOD,
			'organic' => Item::NO,
			'qualities' => [],
			'name' => NULL,
			'packaging' => NULL,
			'locked' => Item::PRICE,
			'unit' => NULL,
			'unitPrice' => $unitPrice,
			'unitPriceInitial' => NULL,
			'number' => 1,
			'price' => NULL,
			'vatRate' => 5.5
		];

	}

}
?>
